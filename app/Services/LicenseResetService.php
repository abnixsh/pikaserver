<?php

namespace App\Services;

use App\Models\DeviceEnrollment;
use App\Models\License;
use App\Models\LicenseTransfer;
use App\Models\ResetRequest;
use App\Models\SecurityLog;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LicenseResetService
{
    public function __construct(
        private readonly SecurityLoggerService $logger,
        private readonly TelegramService $telegram
    ) {
    }

    /**
     * Create a pending reset request (from Telegram bot, API, or admin).
     */
    public function createResetRequest(License $license, array $meta = []): ResetRequest
    {
        $license->loadMissing('application', 'activeEnrollment');
        $status = $license->effectiveStatus();

        if ($status === License::STATUS_SECURITY_LOCKED) {
            throw new RuntimeException('License is SECURITY_LOCKED. Only an administrator can unlock it.');
        }

        if ($status === License::STATUS_BANNED || $license->is_banned) {
            throw new RuntimeException('License is permanently banned.');
        }

        if ($license->remainingResets() <= 0) {
            throw new RuntimeException(sprintf(
                'Reset limit reached (%d/%d). Contact admin %s.',
                $license->reset_count,
                $license->effectiveMaxResets(),
                config('services.stark.admin_contact', '@ImSergioMoreio')
            ));
        }

        $existingOpen = ResetRequest::where('license_id', $license->id)
            ->whereIn('status', [ResetRequest::STATUS_PENDING, ResetRequest::STATUS_APPROVED])
            ->first();

        if ($existingOpen) {
            throw new RuntimeException('There is already an active or pending reset request for this license.');
        }

        $resetRequest = ResetRequest::create([
            'license_id' => $license->id,
            'application_id' => $license->application_id,
            'old_enrollment_id' => $license->active_enrollment_id,
            'status' => ResetRequest::STATUS_PENDING,
            'source' => $meta['source'] ?? 'TELEGRAM',
            'requester_telegram_id' => $meta['requester_telegram_id'] ?? null,
            'requester_telegram_username' => $meta['requester_telegram_username'] ?? null,
            'requester_chat_id' => $meta['requester_chat_id'] ?? null,
            'reason' => $meta['reason'] ?? null,
            'target_installation_uuid' => $meta['target_installation_uuid'] ?? null,
            'old_device_snapshot' => $this->buildDeviceSnapshot($license),
        ]);

        $this->logger->log(
            'RESET_REQUESTED',
            sprintf('Reset request #%d submitted via %s.', $resetRequest->id, $resetRequest->source),
            [
                'application_id' => $license->application_id,
                'license_id' => $license->id,
                'enrollment_id' => $license->active_enrollment_id,
                'actor' => $meta['requester_telegram_username']
                    ? '@' . ltrim($meta['requester_telegram_username'], '@')
                    : ($meta['requester_telegram_id'] ?? $resetRequest->source),
                'ip_address' => $meta['ip_address'] ?? null,
                'context' => [
                    'reset_request_id' => $resetRequest->id,
                    'reason' => $resetRequest->reason,
                ],
            ],
            SecurityLog::SEVERITY_INFO
        );

        $this->telegram->notifyAdminsNewResetRequest($resetRequest, $license);

        return $resetRequest;
    }

    /**
     * Admin-only approval:
     * 1. Record existing device info
     * 2. Revoke old device enrollment
     * 3. Increment reset_count
     * 4. Generate unique one-time reset token
     * 5. Set license to RESET_PENDING
     */
    public function approveReset(int $resetRequestId, array $actor, ?string $note = null, bool $bypassLimit = false): array
    {
        $result = DB::transaction(function () use ($resetRequestId, $actor, $note, $bypassLimit): array {
            $resetRequest = ResetRequest::where('id', $resetRequestId)->lockForUpdate()->first();
            if (!$resetRequest) {
                throw new RuntimeException('Reset request not found.');
            }

            if ($resetRequest->status !== ResetRequest::STATUS_PENDING) {
                throw new RuntimeException("Reset request is already {$resetRequest->status}.");
            }

            $license = License::where('id', $resetRequest->license_id)->lockForUpdate()->first();
            if (!$license) {
                throw new RuntimeException('License not found.');
            }

            $license->load('application');
            $status = $license->effectiveStatus();

            if ($status === License::STATUS_SECURITY_LOCKED) {
                throw new RuntimeException('Cannot approve reset on a SECURITY_LOCKED license. Unlock it first.');
            }

            if ($status === License::STATUS_BANNED || $license->is_banned) {
                throw new RuntimeException('Cannot approve reset on a banned license.');
            }

            if (!$bypassLimit && $license->remainingResets() <= 0) {
                throw new RuntimeException('License has reached its maximum reset limit.');
            }

            // Lock active enrollment & snapshot device info
            $activeEnrollment = null;
            if ($license->active_enrollment_id) {
                $activeEnrollment = DeviceEnrollment::where('id', $license->active_enrollment_id)
                    ->lockForUpdate()
                    ->first();
            }

            $oldSnapshot = $activeEnrollment
                ? $activeEnrollment->toSnapshot()
                : $this->buildDeviceSnapshot($license);

            // Revoke all currently active enrollments for this license
            DeviceEnrollment::where('license_id', $license->id)
                ->where('status', DeviceEnrollment::STATUS_ACTIVE)
                ->update([
                    'status' => DeviceEnrollment::STATUS_REVOKED,
                    'revoked_at' => now(),
                    'revoke_reason' => 'RESET_APPROVED',
                ]);

            $newResetCount = (int) $license->reset_count + 1;
            $plainToken = $this->generateOneTimeToken();
            $tokenHash = hash('sha256', $plainToken);
            $ttlHours = (int) ($license->application?->reset_token_ttl_hours ?? config('services.stark.reset_token_ttl_hours', 24));
            $expiresAt = now()->addHours(max(1, $ttlHours));

            $license->update([
                'status' => License::STATUS_RESET_PENDING,
                'is_used' => false,
                'active_enrollment_id' => null,
                'hwid_hash' => null,
                'reset_count' => $newResetCount,
                'pending_reset_token_hash' => $tokenHash,
            ]);

            $actorLabel = $actor['label'] ?? 'Admin';
            $resetRequest->update([
                'status' => ResetRequest::STATUS_APPROVED,
                'old_enrollment_id' => $activeEnrollment?->id,
                'old_device_snapshot' => $oldSnapshot,
                'reset_token_hash' => $tokenHash,
                'reset_token_encrypted' => Crypt::encryptString($plainToken),
                'reviewed_by_user_id' => $actor['user_id'] ?? null,
                'reviewed_by_telegram_id' => $actor['telegram_id'] ?? null,
                'reviewed_by_label' => $actorLabel,
                'review_note' => $note,
                'approved_at' => now(),
                'expires_at' => $expiresAt,
            ]);

            $transfer = LicenseTransfer::create([
                'license_id' => $license->id,
                'application_id' => $license->application_id,
                'reset_request_id' => $resetRequest->id,
                'from_enrollment_id' => $activeEnrollment?->id,
                'from_device_snapshot' => $oldSnapshot,
                'approved_by' => $actorLabel,
                'reset_number' => $newResetCount,
                'status' => LicenseTransfer::STATUS_AWAITING_ACTIVATION,
                'approved_at' => now(),
            ]);

            $this->logger->log(
                'RESET_APPROVED',
                sprintf(
                    'Reset #%d approved by %s. Old enrollment revoked; license set to RESET_PENDING.',
                    $resetRequest->id,
                    $actorLabel
                ),
                [
                    'application_id' => $license->application_id,
                    'license_id' => $license->id,
                    'enrollment_id' => $activeEnrollment?->id,
                    'actor' => $actorLabel,
                    'installation_uuid' => $activeEnrollment?->installation_uuid,
                    'device_model' => $activeEnrollment?->device_model,
                    'android_version' => $activeEnrollment?->android_version,
                    'context' => [
                        'reset_request_id' => $resetRequest->id,
                        'transfer_id' => $transfer->id,
                        'reset_count' => $newResetCount,
                        'expires_at' => $expiresAt->toIso8601String(),
                    ],
                ],
                SecurityLog::SEVERITY_INFO
            );

            return [
                'reset_request' => $resetRequest->fresh(),
                'license' => $license->fresh(),
                'transfer' => $transfer,
                'plain_token' => $plainToken,
            ];
        });

        // Notify requester via Telegram outside DB transaction
        $this->telegram->notifyRequesterApproved(
            $result['reset_request'],
            $result['license'],
            $result['plain_token']
        );

        return $result;
    }

    /**
     * Reject a pending reset request.
     */
    public function rejectReset(int $resetRequestId, array $actor, ?string $note = null): ResetRequest
    {
        $resetRequest = DB::transaction(function () use ($resetRequestId, $actor, $note): ResetRequest {
            $resetRequest = ResetRequest::where('id', $resetRequestId)->lockForUpdate()->first();
            if (!$resetRequest) {
                throw new RuntimeException('Reset request not found.');
            }

            if ($resetRequest->status !== ResetRequest::STATUS_PENDING) {
                throw new RuntimeException("Reset request is already {$resetRequest->status}.");
            }

            $actorLabel = $actor['label'] ?? 'Admin';
            $resetRequest->update([
                'status' => ResetRequest::STATUS_REJECTED,
                'reviewed_by_user_id' => $actor['user_id'] ?? null,
                'reviewed_by_telegram_id' => $actor['telegram_id'] ?? null,
                'reviewed_by_label' => $actorLabel,
                'review_note' => $note,
            ]);

            $this->logger->log(
                'RESET_REJECTED',
                sprintf('Reset request #%d rejected by %s.', $resetRequest->id, $actorLabel),
                [
                    'application_id' => $resetRequest->application_id,
                    'license_id' => $resetRequest->license_id,
                    'actor' => $actorLabel,
                    'context' => ['note' => $note],
                ],
                SecurityLog::SEVERITY_INFO
            );

            return $resetRequest->fresh();
        });

        $license = License::find($resetRequest->license_id);
        if ($license) {
            $this->telegram->notifyRequesterRejected($resetRequest, $license, $note);
        }

        return $resetRequest;
    }

    /**
     * Trigger and immediately approve a reset directly from the Admin Dashboard.
     */
    public function initiateAdminReset(
        int $licenseId,
        int $adminUserId,
        string $adminLabel,
        ?string $reason = null,
        ?string $targetInstallationUuid = null,
        bool $bypassLimit = false
    ): array {
        $license = License::with('application', 'activeEnrollment')->findOrFail($licenseId);
        $status = $license->effectiveStatus();

        if ($status === License::STATUS_SECURITY_LOCKED) {
            throw new RuntimeException('License is SECURITY_LOCKED. Use Admin Unlock first.');
        }

        if ($status === License::STATUS_BANNED || $license->is_banned) {
            throw new RuntimeException('License is banned. Unban it first.');
        }

        if (!$bypassLimit && $license->remainingResets() <= 0) {
            throw new RuntimeException('Reset limit reached for this license.');
        }

        // Expire any stale pending/approved requests before admin issues a direct reset
        ResetRequest::where('license_id', $license->id)
            ->whereIn('status', [ResetRequest::STATUS_PENDING, ResetRequest::STATUS_APPROVED])
            ->update(['status' => ResetRequest::STATUS_EXPIRED]);

        $resetRequest = ResetRequest::create([
            'license_id' => $license->id,
            'application_id' => $license->application_id,
            'old_enrollment_id' => $license->active_enrollment_id,
            'status' => ResetRequest::STATUS_PENDING,
            'source' => 'ADMIN_PANEL',
            'reason' => $reason ?: 'Initiated by administrator',
            'target_installation_uuid' => $targetInstallationUuid ?: null,
            'old_device_snapshot' => $this->buildDeviceSnapshot($license),
        ]);

        return $this->approveReset(
            $resetRequest->id,
            ['user_id' => $adminUserId, 'label' => $adminLabel],
            $reason,
            $bypassLimit
        );
    }

    /**
     * Admin-only unlock for a SECURITY_LOCKED license after investigation.
     * Mode 'UNBOUND' clears binding so any first device can re-enroll.
     * Mode 'RESET_PENDING' issues a fresh one-time reset token.
     */
    public function unlockSecurityLockedLicense(
        int $licenseId,
        int $adminUserId,
        string $adminLabel,
        string $mode = 'UNBOUND',
        ?string $note = null,
        ?string $targetInstallationUuid = null
    ): array {
        return DB::transaction(function () use ($licenseId, $adminUserId, $adminLabel, $mode, $note, $targetInstallationUuid): array {
            $license = License::with('application')->where('id', $licenseId)->lockForUpdate()->first();
            if (!$license) {
                throw new RuntimeException('License not found.');
            }

            if ($license->effectiveStatus() !== License::STATUS_SECURITY_LOCKED) {
                throw new RuntimeException('License is not currently SECURITY_LOCKED.');
            }

            // Ensure all previous enrollments are revoked
            DeviceEnrollment::where('license_id', $license->id)
                ->where('status', DeviceEnrollment::STATUS_ACTIVE)
                ->update([
                    'status' => DeviceEnrollment::STATUS_REVOKED,
                    'revoked_at' => now(),
                    'revoke_reason' => 'ADMIN_UNLOCKED',
                ]);

            // Close any previous pending/approved/locked reset requests
            ResetRequest::where('license_id', $license->id)
                ->whereIn('status', [ResetRequest::STATUS_PENDING, ResetRequest::STATUS_APPROVED])
                ->update(['status' => ResetRequest::STATUS_EXPIRED]);

            $plainToken = null;
            if ($mode === 'RESET_PENDING') {
                $plainToken = $this->generateOneTimeToken();
                $tokenHash = hash('sha256', $plainToken);
                $ttlHours = (int) ($license->application?->reset_token_ttl_hours ?? config('services.stark.reset_token_ttl_hours', 24));
                $expiresAt = now()->addHours(max(1, $ttlHours));

                $resetRequest = ResetRequest::create([
                    'license_id' => $license->id,
                    'application_id' => $license->application_id,
                    'status' => ResetRequest::STATUS_APPROVED,
                    'source' => 'ADMIN_UNLOCK',
                    'reason' => $note ?: 'Unlocked by admin with one-time reset token',
                    'target_installation_uuid' => $targetInstallationUuid ?: null,
                    'reset_token_hash' => $tokenHash,
                    'reset_token_encrypted' => Crypt::encryptString($plainToken),
                    'reviewed_by_user_id' => $adminUserId,
                    'reviewed_by_label' => $adminLabel,
                    'approved_at' => now(),
                    'expires_at' => $expiresAt,
                ]);

                LicenseTransfer::create([
                    'license_id' => $license->id,
                    'application_id' => $license->application_id,
                    'reset_request_id' => $resetRequest->id,
                    'approved_by' => $adminLabel,
                    'reset_number' => (int) $license->reset_count,
                    'status' => LicenseTransfer::STATUS_AWAITING_ACTIVATION,
                    'approved_at' => now(),
                ]);

                $license->update([
                    'status' => License::STATUS_RESET_PENDING,
                    'is_used' => false,
                    'is_banned' => false,
                    'ban_reason' => null,
                    'banned_at' => null,
                    'active_enrollment_id' => null,
                    'hwid_hash' => null,
                    'pending_reset_token_hash' => $tokenHash,
                    'unlocked_at' => now(),
                    'unlocked_by' => $adminUserId,
                ]);
            } else {
                $license->update([
                    'status' => License::STATUS_UNBOUND,
                    'is_used' => false,
                    'is_banned' => false,
                    'ban_reason' => null,
                    'banned_at' => null,
                    'active_enrollment_id' => null,
                    'hwid_hash' => null,
                    'pending_reset_token_hash' => null,
                    'unlocked_at' => now(),
                    'unlocked_by' => $adminUserId,
                ]);
            }

            $this->logger->log(
                'ADMIN_UNLOCKED',
                sprintf('SECURITY_LOCKED license unlocked by %s (mode: %s).', $adminLabel, $mode),
                [
                    'application_id' => $license->application_id,
                    'license_id' => $license->id,
                    'actor' => $adminLabel,
                    'context' => [
                        'mode' => $mode,
                        'note' => $note,
                    ],
                ],
                SecurityLog::SEVERITY_INFO
            );

            return [
                'license' => $license->fresh(),
                'plain_token' => $plainToken,
            ];
        });
    }

    /**
     * Permanently ban a license and revoke its active device.
     */
    public function permanentlyBanLicense(int $licenseId, string $actorLabel, ?string $reason = null): License
    {
        return DB::transaction(function () use ($licenseId, $actorLabel, $reason): License {
            $license = License::where('id', $licenseId)->lockForUpdate()->first();
            if (!$license) {
                throw new RuntimeException('License not found.');
            }

            DeviceEnrollment::where('license_id', $license->id)
                ->where('status', DeviceEnrollment::STATUS_ACTIVE)
                ->update([
                    'status' => DeviceEnrollment::STATUS_REVOKED,
                    'revoked_at' => now(),
                    'revoke_reason' => 'LICENSE_BANNED',
                ]);

            ResetRequest::where('license_id', $license->id)
                ->whereIn('status', [ResetRequest::STATUS_PENDING, ResetRequest::STATUS_APPROVED])
                ->update(['status' => ResetRequest::STATUS_REJECTED]);

            $banReason = $reason ?: 'Banned by Admin';
            $license->update([
                'status' => License::STATUS_BANNED,
                'is_banned' => true,
                'ban_reason' => $banReason,
                'banned_at' => now(),
                'pending_reset_token_hash' => null,
            ]);

            $this->logger->log(
                'ADMIN_BANNED',
                sprintf('License permanently banned by %s: %s', $actorLabel, $banReason),
                [
                    'application_id' => $license->application_id,
                    'license_id' => $license->id,
                    'actor' => $actorLabel,
                ],
                SecurityLog::SEVERITY_WARNING
            );

            return $license->fresh();
        });
    }

    /**
     * Unban a permanently banned license (restores ACTIVE if it still has an enrollment, else UNBOUND).
     */
    public function unbanLicense(int $licenseId, string $actorLabel): License
    {
        return DB::transaction(function () use ($licenseId, $actorLabel): License {
            $license = License::where('id', $licenseId)->lockForUpdate()->first();
            if (!$license) {
                throw new RuntimeException('License not found.');
            }

            $restoredStatus = $license->active_enrollment_id ? License::STATUS_ACTIVE : License::STATUS_UNBOUND;
            if ($license->active_enrollment_id) {
                DeviceEnrollment::where('id', $license->active_enrollment_id)
                    ->where('status', DeviceEnrollment::STATUS_REVOKED)
                    ->where('revoke_reason', 'LICENSE_BANNED')
                    ->update([
                        'status' => DeviceEnrollment::STATUS_ACTIVE,
                        'revoked_at' => null,
                        'revoke_reason' => null,
                    ]);
            }

            $license->update([
                'status' => $restoredStatus,
                'is_banned' => false,
                'ban_reason' => null,
                'banned_at' => null,
                'is_used' => $restoredStatus === License::STATUS_ACTIVE,
            ]);

            $this->logger->log(
                'ADMIN_UNBANNED',
                sprintf('License unbanned by %s (restored to %s).', $actorLabel, $restoredStatus),
                [
                    'application_id' => $license->application_id,
                    'license_id' => $license->id,
                    'actor' => $actorLabel,
                ],
                SecurityLog::SEVERITY_INFO
            );

            return $license->fresh();
        });
    }

    private function generateOneTimeToken(): string
    {
        return sprintf(
            'STRK-%s-%s-%s',
            strtoupper(bin2hex(random_bytes(3))),
            strtoupper(bin2hex(random_bytes(3))),
            strtoupper(bin2hex(random_bytes(3)))
        );
    }

    private function buildDeviceSnapshot(License $license): ?array
    {
        if ($license->activeEnrollment) {
            return $license->activeEnrollment->toSnapshot();
        }

        if ($license->hwid_hash || $license->ip_address) {
            return [
                'legacy_hwid' => $license->hwid_hash,
                'ip_address' => $license->ip_address,
                'country' => $license->country,
                'isp' => $license->isp,
                'last_login_at' => $license->last_login_at?->toIso8601String(),
            ];
        }

        return null;
    }
}
