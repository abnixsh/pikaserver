<?php

namespace App\Services;

use App\Models\Application;
use App\Models\DeviceChallenge;
use App\Models\DeviceEnrollment;
use App\Models\License;
use App\Models\LicenseTransfer;
use App\Models\ResetRequest;
use App\Models\SecurityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LicenseAuthService
{
    public function __construct(
        private readonly SignatureVerifierService $verifier,
        private readonly SecurityLoggerService $logger,
        private readonly TelegramService $telegram
    ) {
    }

    /**
     * Resolve and verify owner + application credentials.
     */
    public function resolveApplication(string $ownerId, string $appName, string $secret): array
    {
        $owner = User::where('owner_id', trim($ownerId))->first();
        if (!$owner) {
            return [
                'ok' => false,
                'http_status' => 404,
                'code' => 'OWNER_NOT_FOUND',
                'message' => 'Owner not found',
            ];
        }

        $application = Application::where('name', trim($appName))
            ->where('secret', trim($secret))
            ->first();

        if (!$application) {
            return [
                'ok' => false,
                'http_status' => 404,
                'code' => 'APPLICATION_NOT_FOUND',
                'message' => 'Application not found',
            ];
        }

        if ((int) $application->user_id !== (int) $owner->id) {
            return [
                'ok' => false,
                'http_status' => 404,
                'code' => 'OWNER_APPLICATION_MISMATCH',
                'message' => 'Owner does not have this application',
            ];
        }

        if (!$application->is_active) {
            return [
                'ok' => false,
                'http_status' => 403,
                'code' => 'APPLICATION_DISABLED',
                'message' => 'Application is currently disabled by administrator',
            ];
        }

        return [
            'ok' => true,
            'owner' => $owner,
            'application' => $application,
        ];
    }

    /**
     * Issue a single-use cryptographic challenge nonce for challenge-response auth.
     */
    public function issueChallenge(Application $application, array $input, ?string $requestIp): array
    {
        $ttlSeconds = max(30, (int) config('services.stark.challenge_ttl_seconds', 180));
        $challengeId = 'CHL-' . bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(32));
        $expiresAt = now()->addSeconds($ttlSeconds);

        DeviceChallenge::create([
            'challenge_id' => $challengeId,
            'nonce' => $nonce,
            'application_id' => $application->id,
            'license_key' => isset($input['license_key']) ? trim((string) $input['license_key']) : null,
            'installation_uuid' => isset($input['installation_uuid']) ? trim((string) $input['installation_uuid']) : null,
            'ip_address' => $this->resolveIp($input['ip_address'] ?? null, $requestIp),
            'expires_at' => $expiresAt,
        ]);

        return [
            'status' => 'success',
            'challenge_id' => $challengeId,
            'nonce' => $nonce,
            'expires_at' => $expiresAt->toIso8601String(),
            'ttl_seconds' => $ttlSeconds,
        ];
    }

    /**
     * Challenge-response device enrollment and authentication (activate / verify / auth).
     * Uses database transactions + InnoDB row-level locks to prevent activation race conditions.
     */
    public function authenticateDevice(Application $application, array $input, ?string $requestIp, string $mode = 'auth'): array
    {
        $licenseKey = trim((string) $input['license_key']);
        $installationUuid = trim((string) $input['installation_uuid']);
        $challengeId = trim((string) $input['challenge_id']);
        $signature = (string) $input['signature'];
        $timestamp = isset($input['timestamp']) ? (string) $input['timestamp'] : null;
        $algorithm = strtoupper(trim((string) ($input['key_algorithm'] ?? SignatureVerifierService::ALGO_ECDSA_P256)));
        $ipAddress = $this->resolveIp($input['ip_address'] ?? null, $requestIp);

        $pendingSecurityAlert = null;

        $result = DB::transaction(function () use (
            $application,
            $input,
            $licenseKey,
            $installationUuid,
            $challengeId,
            $signature,
            $timestamp,
            $algorithm,
            $ipAddress,
            $mode,
            &$pendingSecurityAlert
        ): array {
            // 1. Atomically consume challenge nonce
            $challenge = DeviceChallenge::where('challenge_id', $challengeId)
                ->where('application_id', $application->id)
                ->lockForUpdate()
                ->first();

            if (!$challenge || $challenge->used_at !== null || $challenge->expires_at->isPast()) {
                return [
                    'http_status' => 401,
                    'body' => [
                        'status' => 'error',
                        'code' => 'CHALLENGE_INVALID',
                        'message' => 'Challenge expired or already used. Request a fresh challenge.',
                    ],
                ];
            }

            if ($challenge->license_key && !hash_equals($challenge->license_key, $licenseKey)) {
                return [
                    'http_status' => 401,
                    'body' => [
                        'status' => 'error',
                        'code' => 'CHALLENGE_MISMATCH',
                        'message' => 'Challenge does not match the provided license key.',
                    ],
                ];
            }

            if ($challenge->installation_uuid && !hash_equals($challenge->installation_uuid, $installationUuid)) {
                return [
                    'http_status' => 401,
                    'body' => [
                        'status' => 'error',
                        'code' => 'CHALLENGE_MISMATCH',
                        'message' => 'Challenge does not match the provided installation.',
                    ],
                ];
            }

            $challenge->update(['used_at' => now()]);

            // 2. Row-level lock on the license
            $license = License::where('application_id', $application->id)
                ->where('license_key', $licenseKey)
                ->lockForUpdate()
                ->first();

            if (!$license) {
                return [
                    'http_status' => 404,
                    'body' => [
                        'status' => 'error',
                        'code' => 'LICENSE_NOT_FOUND',
                        'message' => 'License not found',
                    ],
                ];
            }

            $status = $license->effectiveStatus();

            // 3. Always reject SECURITY_LOCKED with the exact required message
            if ($status === License::STATUS_SECURITY_LOCKED) {
                $this->logger->log(
                    'SECURITY_LOCKED_ACCESS_ATTEMPT',
                    'Blocked login/activation attempt on SECURITY_LOCKED license.',
                    $this->deviceLogContext($application, $license, $input, $ipAddress),
                    SecurityLog::SEVERITY_WARNING
                );

                return [
                    'http_status' => 403,
                    'body' => [
                        'status' => 'error',
                        'code' => License::STATUS_SECURITY_LOCKED,
                        'license_status' => License::STATUS_SECURITY_LOCKED,
                        'message' => License::SECURITY_LOCKED_MESSAGE,
                    ],
                ];
            }

            // 4. Check permanent ban
            if ($status === License::STATUS_BANNED || $license->is_banned) {
                return [
                    'http_status' => 403,
                    'body' => [
                        'status' => 'error',
                        'code' => 'LICENSE_BANNED',
                        'license_status' => License::STATUS_BANNED,
                        'message' => 'License is banned',
                        'ban_reason' => $license->ban_reason,
                    ],
                ];
            }

            // 5. Check expiration (nullable expires_at = lifetime license)
            if ($license->isExpired()) {
                return [
                    'http_status' => 403,
                    'body' => [
                        'status' => 'error',
                        'code' => 'LICENSE_EXPIRED',
                        'license_status' => 'EXPIRED',
                        'message' => 'License is expired',
                    ],
                ];
            }

            // 6A. UNBOUND -> First activation
            if ($status === License::STATUS_UNBOUND) {
                $publicKeyRaw = (string) ($input['public_key'] ?? '');
                try {
                    $normalizedKey = $this->verifier->normalizePublicKey($publicKeyRaw, $algorithm);
                } catch (InvalidArgumentException $e) {
                    return [
                        'http_status' => 422,
                        'body' => [
                            'status' => 'error',
                            'code' => 'INVALID_PUBLIC_KEY',
                            'message' => $e->getMessage(),
                        ],
                    ];
                }

                if (!$this->verifier->verifyChallengeSignature(
                    $challenge->nonce,
                    $licenseKey,
                    $installationUuid,
                    $timestamp,
                    $signature,
                    $normalizedKey,
                    $algorithm
                )) {
                    $this->logger->log(
                        'SIGNATURE_INVALID',
                        'Invalid signature during initial device activation.',
                        $this->deviceLogContext($application, $license, $input, $ipAddress),
                        SecurityLog::SEVERITY_WARNING
                    );

                    return [
                        'http_status' => 401,
                        'body' => [
                            'status' => 'error',
                            'code' => 'SIGNATURE_INVALID',
                            'message' => 'Cryptographic device signature verification failed.',
                        ],
                    ];
                }

                $enrollment = $this->createEnrollment($application, $license, $installationUuid, $normalizedKey, $algorithm, $input, $ipAddress);

                $license->update([
                    'status' => License::STATUS_ACTIVE,
                    'is_used' => true,
                    'active_enrollment_id' => $enrollment->id,
                    'hwid_hash' => $enrollment->enrollment_id,
                    'ip_address' => $ipAddress,
                    'country' => $input['country'] ?? $license->country,
                    'isp' => $input['isp'] ?? $license->isp,
                    'last_login_at' => now(),
                ]);

                $this->logger->log(
                    'DEVICE_ENROLLED',
                    sprintf('Device %s enrolled for first activation.', $enrollment->enrollment_id),
                    $this->deviceLogContext($application, $license, $input, $ipAddress, $enrollment->id),
                    SecurityLog::SEVERITY_INFO
                );

                return [
                    'http_status' => 200,
                    'body' => $this->buildSuccessPayload(
                        $application,
                        $license->fresh(),
                        $enrollment,
                        'License activated successfully on this device'
                    ),
                ];
            }

            // 6B. RESET_PENDING -> Allow ONLY the authorized device with valid one-time reset token;
            //                    any unauthorized attempt triggers automatic SECURITY_LOCKED.
            if ($status === License::STATUS_RESET_PENDING) {
                $resetRequest = ResetRequest::where('license_id', $license->id)
                    ->where('status', ResetRequest::STATUS_APPROVED)
                    ->whereNull('consumed_at')
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                $providedToken = trim((string) ($input['reset_token'] ?? ''));
                $providedEnrollmentId = trim((string) ($input['enrollment_id'] ?? ''));

                // Check if a revoked device from an earlier binding is trying to reuse its old enrollment
                $isRevokedDevice = $providedEnrollmentId !== '' && DeviceEnrollment::where('license_id', $license->id)
                    ->where('enrollment_id', $providedEnrollmentId)
                    ->where('status', DeviceEnrollment::STATUS_REVOKED)
                    ->exists();

                $tokenHashMatches = $resetRequest
                    && $providedToken !== ''
                    && $resetRequest->reset_token_hash
                    && hash_equals($resetRequest->reset_token_hash, hash('sha256', $providedToken));

                $uuidAllowed = !$resetRequest
                    || !$resetRequest->target_installation_uuid
                    || hash_equals($resetRequest->target_installation_uuid, $installationUuid);

                if (!$tokenHashMatches || !$uuidAllowed || $isRevokedDevice) {
                    $reason = $isRevokedDevice
                        ? 'Revoked old device attempted activation while RESET_PENDING'
                        : ($providedToken === ''
                            ? 'Missing one-time reset token while RESET_PENDING'
                            : (!$uuidAllowed
                                ? 'Installation UUID does not match approved reset target'
                                : 'Invalid one-time reset token while RESET_PENDING'));

                    $pendingSecurityAlert = [
                        'license' => $license,
                        'reason' => $reason,
                        'context' => [
                            'installation_uuid' => $installationUuid,
                            'device_model' => $input['device_model'] ?? null,
                            'android_version' => $input['android_version'] ?? null,
                            'ip_address' => $ipAddress,
                        ],
                    ];

                    return $this->triggerSecurityLock($application, $license, $resetRequest, $reason, $input, $ipAddress);
                }

                if ($resetRequest->expires_at !== null && $resetRequest->expires_at->isPast()) {
                    return [
                        'http_status' => 403,
                        'body' => [
                            'status' => 'error',
                            'code' => 'RESET_TOKEN_EXPIRED',
                            'license_status' => License::STATUS_RESET_PENDING,
                            'message' => 'One-time reset authorization has expired. Please request a fresh reset.',
                        ],
                    ];
                }

                // Token & target UUID valid -> verify new device's cryptographic public key + signature
                $publicKeyRaw = (string) ($input['public_key'] ?? '');
                try {
                    $normalizedKey = $this->verifier->normalizePublicKey($publicKeyRaw, $algorithm);
                } catch (InvalidArgumentException $e) {
                    return [
                        'http_status' => 422,
                        'body' => [
                            'status' => 'error',
                            'code' => 'INVALID_PUBLIC_KEY',
                            'message' => $e->getMessage(),
                        ],
                    ];
                }

                if (!$this->verifier->verifyChallengeSignature(
                    $challenge->nonce,
                    $licenseKey,
                    $installationUuid,
                    $timestamp,
                    $signature,
                    $normalizedKey,
                    $algorithm
                )) {
                    $reason = 'Invalid cryptographic signature during RESET_PENDING activation';
                    $pendingSecurityAlert = [
                        'license' => $license,
                        'reason' => $reason,
                        'context' => [
                            'installation_uuid' => $installationUuid,
                            'device_model' => $input['device_model'] ?? null,
                            'android_version' => $input['android_version'] ?? null,
                            'ip_address' => $ipAddress,
                        ],
                    ];

                    return $this->triggerSecurityLock($application, $license, $resetRequest, $reason, $input, $ipAddress);
                }

                // Authorized reset activation! Enroll new device & consume one-time token atomically.
                $newEnrollment = $this->createEnrollment($application, $license, $installationUuid, $normalizedKey, $algorithm, $input, $ipAddress);

                $resetRequest->update([
                    'status' => ResetRequest::STATUS_CONSUMED,
                    'consumed_at' => now(),
                    'consumed_enrollment_id' => $newEnrollment->id,
                ]);

                LicenseTransfer::where('reset_request_id', $resetRequest->id)
                    ->where('status', LicenseTransfer::STATUS_AWAITING_ACTIVATION)
                    ->update([
                        'to_enrollment_id' => $newEnrollment->id,
                        'to_device_snapshot' => $newEnrollment->toSnapshot(),
                        'status' => LicenseTransfer::STATUS_COMPLETED,
                        'completed_at' => now(),
                    ]);

                $license->update([
                    'status' => License::STATUS_ACTIVE,
                    'is_used' => true,
                    'active_enrollment_id' => $newEnrollment->id,
                    'hwid_hash' => $newEnrollment->enrollment_id,
                    'pending_reset_token_hash' => null,
                    'ip_address' => $ipAddress,
                    'country' => $input['country'] ?? $license->country,
                    'isp' => $input['isp'] ?? $license->isp,
                    'last_login_at' => now(),
                ]);

                $this->logger->log(
                    'RESET_CONSUMED',
                    sprintf('Authorized reset completed; new device %s enrolled and token consumed.', $newEnrollment->enrollment_id),
                    $this->deviceLogContext($application, $license, $input, $ipAddress, $newEnrollment->id, [
                        'reset_request_id' => $resetRequest->id,
                    ]),
                    SecurityLog::SEVERITY_INFO
                );

                return [
                    'http_status' => 200,
                    'body' => $this->buildSuccessPayload(
                        $application,
                        $license->fresh(),
                        $newEnrollment,
                        'License activated successfully on authorized new device'
                    ),
                ];
            }

            // 6C. ACTIVE -> Verify existing enrolled installation (never overwrite binding!)
            $activeEnrollment = $license->active_enrollment_id
                ? DeviceEnrollment::where('id', $license->active_enrollment_id)->lockForUpdate()->first()
                : null;

            if (!$activeEnrollment || $activeEnrollment->status !== DeviceEnrollment::STATUS_ACTIVE) {
                $this->logger->log(
                    'ENROLLMENT_MISSING',
                    'Active license missing valid enrollment record.',
                    $this->deviceLogContext($application, $license, $input, $ipAddress),
                    SecurityLog::SEVERITY_WARNING
                );

                return [
                    'http_status' => 403,
                    'body' => [
                        'status' => 'error',
                        'code' => 'DEVICE_ENROLLMENT_INVALID',
                        'message' => 'Device enrollment is invalid or revoked. Request a device reset.',
                    ],
                ];
            }

            $uuidMatches = hash_equals($activeEnrollment->installation_uuid, $installationUuid);
            $providedEnrollmentId = trim((string) ($input['enrollment_id'] ?? ''));
            $enrollmentIdMatches = $providedEnrollmentId === '' || hash_equals($activeEnrollment->enrollment_id, $providedEnrollmentId);

            $publicKeyMatches = true;
            if (!empty($input['public_key'])) {
                try {
                    $normalizedIncoming = $this->verifier->normalizePublicKey((string) $input['public_key'], $algorithm);
                    $publicKeyMatches = hash_equals(
                        $activeEnrollment->public_key_fingerprint,
                        $this->verifier->fingerprint($normalizedIncoming)
                    );
                } catch (InvalidArgumentException) {
                    $publicKeyMatches = false;
                }
            }

            $signatureValid = $uuidMatches
                && $enrollmentIdMatches
                && $publicKeyMatches
                && $this->verifier->verifyChallengeSignature(
                    $challenge->nonce,
                    $licenseKey,
                    $installationUuid,
                    $timestamp,
                    $signature,
                    $activeEnrollment->public_key,
                    $activeEnrollment->key_algorithm
                );

            if (!$signatureValid) {
                $mismatchReason = !$uuidMatches
                    ? 'Different installation UUID attempted login on ACTIVE license'
                    : (!$enrollmentIdMatches
                        ? 'Mismatched enrollment_id attempted login on ACTIVE license'
                        : (!$publicKeyMatches
                            ? 'Public key mismatch on ACTIVE license'
                            : 'Cryptographic signature verification failed on ACTIVE license'));

                if ($application->lock_on_device_mismatch && (!$uuidMatches || !$publicKeyMatches || !$enrollmentIdMatches)) {
                    $pendingSecurityAlert = [
                        'license' => $license,
                        'reason' => $mismatchReason,
                        'context' => [
                            'installation_uuid' => $installationUuid,
                            'device_model' => $input['device_model'] ?? null,
                            'android_version' => $input['android_version'] ?? null,
                            'ip_address' => $ipAddress,
                        ],
                    ];

                    return $this->triggerSecurityLock($application, $license, null, $mismatchReason, $input, $ipAddress);
                }

                $this->logger->log(
                    'DEVICE_MISMATCH_ATTEMPT',
                    $mismatchReason,
                    $this->deviceLogContext($application, $license, $input, $ipAddress, $activeEnrollment->id),
                    SecurityLog::SEVERITY_WARNING
                );

                return [
                    'http_status' => 403,
                    'body' => [
                        'status' => 'error',
                        'code' => 'DEVICE_MISMATCH',
                        'license_status' => License::STATUS_ACTIVE,
                        'message' => 'License is already bound to another authorized device. Request a device reset if you changed devices.',
                    ],
                ];
            }

            // Same authorized installation -> update diagnostics only (never break on changed Android ID/IP/OS!)
            $activeEnrollment->update([
                'last_verified_at' => now(),
                'android_id' => $input['android_id'] ?? $activeEnrollment->android_id,
                'device_model' => $input['device_model'] ?? $activeEnrollment->device_model,
                'android_version' => $input['android_version'] ?? $activeEnrollment->android_version,
                'app_version' => $input['app_version'] ?? $activeEnrollment->app_version,
                'is_virtual_env' => array_key_exists('is_virtual_env', $input)
                    ? (bool) $input['is_virtual_env']
                    : $activeEnrollment->is_virtual_env,
                'ip_address' => $ipAddress ?? $activeEnrollment->ip_address,
                'country' => $input['country'] ?? $activeEnrollment->country,
                'isp' => $input['isp'] ?? $activeEnrollment->isp,
            ]);

            $license->update([
                'last_login_at' => now(),
                'ip_address' => $ipAddress ?? $license->ip_address,
                'country' => $input['country'] ?? $license->country,
                'isp' => $input['isp'] ?? $license->isp,
            ]);

            $this->logger->log(
                'LOGIN_VERIFIED',
                sprintf('Authorized device %s verified (%s).', $activeEnrollment->enrollment_id, $mode),
                $this->deviceLogContext($application, $license, $input, $ipAddress, $activeEnrollment->id),
                SecurityLog::SEVERITY_INFO
            );

            return [
                'http_status' => 200,
                'body' => $this->buildSuccessPayload(
                    $application,
                    $license->fresh(),
                    $activeEnrollment->fresh(),
                    'License is valid'
                ),
            ];
        });

        if ($pendingSecurityAlert !== null) {
            $this->telegram->notifyAdminsSecurityLock(
                $pendingSecurityAlert['license']->fresh(),
                $pendingSecurityAlert['reason'],
                $pendingSecurityAlert['context']
            );
        }

        return $result;
    }

    /**
     * Read-only license status check (never alters device bindings or locks).
     */
    public function getReadOnlyStatus(Application $application, string $licenseKey, ?string $installationUuid = null): array
    {
        $license = License::with('activeEnrollment')
            ->where('application_id', $application->id)
            ->where('license_key', trim($licenseKey))
            ->first();

        if (!$license) {
            return [
                'http_status' => 404,
                'body' => [
                    'status' => 'error',
                    'code' => 'LICENSE_NOT_FOUND',
                    'message' => 'License not found',
                ],
            ];
        }

        $status = $license->effectiveStatus();
        $isBoundToThisDevice = $installationUuid
            && $license->activeEnrollment
            && hash_equals($license->activeEnrollment->installation_uuid, trim($installationUuid));

        return [
            'http_status' => 200,
            'body' => [
                'status' => 'success',
                'license_status' => $status,
                'is_expired' => $license->isExpired(),
                'is_bound_to_device' => (bool) $isBoundToThisDevice,
                'enrollment_id' => $isBoundToThisDevice ? $license->activeEnrollment->enrollment_id : null,
                'reset_count' => (int) $license->reset_count,
                'max_resets' => $license->effectiveMaxResets(),
                'remaining_resets' => $license->remainingResets(),
                'expires_at' => $license->expires_at?->toIso8601String(),
                'message' => $status === License::STATUS_SECURITY_LOCKED ? License::SECURITY_LOCKED_MESSAGE : null,
            ],
        ];
    }

    /**
     * Backward-compatible /api/check-license handler with transaction locking,
     * fixed expiration/null checks, and RESET_PENDING -> SECURITY_LOCKED enforcement.
     */
    public function checkLegacyLicense(Application $application, array $input, ?string $requestIp): array
    {
        $licenseKey = trim((string) $input['license_key']);
        $deviceIdentifier = trim((string) ($input['installation_uuid'] ?? $input['hwid'] ?? ''));
        $ipAddress = $this->resolveIp($input['ip_address'] ?? null, $requestIp);
        $pendingSecurityAlert = null;

        if ($deviceIdentifier === '') {
            return [
                'http_status' => 422,
                'body' => [
                    'status' => 'error',
                    'code' => 'DEVICE_ID_REQUIRED',
                    'message' => 'A valid hardware/installation identifier (hwid or installation_uuid) is required.',
                ],
            ];
        }

        $result = DB::transaction(function () use ($application, $input, $licenseKey, $deviceIdentifier, $ipAddress, &$pendingSecurityAlert): array {
            $license = License::where('application_id', $application->id)
                ->where('license_key', $licenseKey)
                ->lockForUpdate()
                ->first();

            if (!$license) {
                return [
                    'http_status' => 404,
                    'body' => [
                        'status' => 'error',
                        'code' => 'LICENSE_NOT_FOUND',
                        'message' => 'License not found',
                    ],
                ];
            }

            $status = $license->effectiveStatus();

            if ($status === License::STATUS_SECURITY_LOCKED) {
                return [
                    'http_status' => 403,
                    'body' => [
                        'status' => 'error',
                        'code' => License::STATUS_SECURITY_LOCKED,
                        'license_status' => License::STATUS_SECURITY_LOCKED,
                        'message' => License::SECURITY_LOCKED_MESSAGE,
                    ],
                ];
            }

            if ($status === License::STATUS_BANNED || $license->is_banned) {
                return [
                    'http_status' => 403,
                    'body' => [
                        'status' => 'error',
                        'code' => 'LICENSE_BANNED',
                        'message' => 'License is banned',
                        'ban_reason' => $license->ban_reason,
                    ],
                ];
            }

            if ($license->isExpired()) {
                return [
                    'http_status' => 403,
                    'body' => [
                        'status' => 'error',
                        'code' => 'LICENSE_EXPIRED',
                        'message' => 'License is expired',
                    ],
                ];
            }

            if ($status === License::STATUS_RESET_PENDING) {
                $resetRequest = ResetRequest::where('license_id', $license->id)
                    ->where('status', ResetRequest::STATUS_APPROVED)
                    ->whereNull('consumed_at')
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                $providedToken = trim((string) ($input['reset_token'] ?? ''));
                $tokenValid = $resetRequest
                    && $providedToken !== ''
                    && $resetRequest->reset_token_hash
                    && hash_equals($resetRequest->reset_token_hash, hash('sha256', $providedToken))
                    && ($resetRequest->expires_at === null || $resetRequest->expires_at->isFuture());

                $uuidAllowed = !$resetRequest
                    || !$resetRequest->target_installation_uuid
                    || hash_equals($resetRequest->target_installation_uuid, $deviceIdentifier);

                if (!$tokenValid || !$uuidAllowed) {
                    $reason = 'Unauthorized legacy activation attempt during RESET_PENDING';
                    $pendingSecurityAlert = [
                        'license' => $license,
                        'reason' => $reason,
                        'context' => [
                            'installation_uuid' => $deviceIdentifier,
                            'device_model' => $input['device_model'] ?? null,
                            'android_version' => $input['android_version'] ?? null,
                            'ip_address' => $ipAddress,
                        ],
                    ];

                    return $this->triggerSecurityLock($application, $license, $resetRequest, $reason, $input, $ipAddress, $deviceIdentifier);
                }

                // Valid reset token on legacy endpoint -> consume & re-bind
                $resetRequest->update([
                    'status' => ResetRequest::STATUS_CONSUMED,
                    'consumed_at' => now(),
                ]);

                LicenseTransfer::where('reset_request_id', $resetRequest->id)
                    ->where('status', LicenseTransfer::STATUS_AWAITING_ACTIVATION)
                    ->update([
                        'to_device_snapshot' => [
                            'legacy_hwid' => $deviceIdentifier,
                            'ip_address' => $ipAddress,
                        ],
                        'status' => LicenseTransfer::STATUS_COMPLETED,
                        'completed_at' => now(),
                    ]);

                $license->update([
                    'status' => License::STATUS_ACTIVE,
                    'is_used' => true,
                    'hwid_hash' => $deviceIdentifier,
                    'pending_reset_token_hash' => null,
                    'ip_address' => $ipAddress,
                    'country' => $input['country'] ?? $license->country,
                    'isp' => $input['isp'] ?? $license->isp,
                    'last_login_at' => now(),
                ]);

                return [
                    'http_status' => 200,
                    'body' => [
                        'status' => 'success',
                        'license_status' => License::STATUS_ACTIVE,
                        'message' => 'License activated successfully on this device',
                        'expires_at' => $license->expires_at?->toIso8601String(),
                    ],
                ];
            }

            if ($status === License::STATUS_UNBOUND && !$license->is_used) {
                $license->update([
                    'status' => License::STATUS_ACTIVE,
                    'is_used' => true,
                    'hwid_hash' => $deviceIdentifier,
                    'ip_address' => $ipAddress,
                    'mac_address' => $input['mac_address'] ?? null,
                    'country' => $input['country'] ?? null,
                    'isp' => $input['isp'] ?? null,
                    'last_login_at' => now(),
                ]);

                $this->logger->log(
                    'LEGACY_DEVICE_BOUND',
                    'License bound via legacy check-license endpoint.',
                    $this->deviceLogContext($application, $license, $input, $ipAddress, null, [], $deviceIdentifier),
                    SecurityLog::SEVERITY_INFO
                );

                return [
                    'http_status' => 200,
                    'body' => [
                        'status' => 'success',
                        'license_status' => License::STATUS_ACTIVE,
                        'message' => 'License activated successfully on this device',
                        'expires_at' => $license->expires_at?->toIso8601String(),
                    ],
                ];
            }

            // ACTIVE license check
            $activeEnrollment = $license->active_enrollment_id
                ? DeviceEnrollment::find($license->active_enrollment_id)
                : null;

            $matchesBound = ($license->hwid_hash && hash_equals($license->hwid_hash, $deviceIdentifier))
                || ($activeEnrollment && (
                    hash_equals($activeEnrollment->installation_uuid, $deviceIdentifier)
                    || hash_equals($activeEnrollment->enrollment_id, $deviceIdentifier)
                ));

            if (!$matchesBound) {
                $this->logger->log(
                    'DEVICE_MISMATCH_ATTEMPT',
                    'Different device identifier attempted legacy check-license on ACTIVE license.',
                    $this->deviceLogContext($application, $license, $input, $ipAddress, $activeEnrollment?->id, [], $deviceIdentifier),
                    SecurityLog::SEVERITY_WARNING
                );

                return [
                    'http_status' => 403,
                    'body' => [
                        'status' => 'error',
                        'code' => 'DEVICE_MISMATCH',
                        'message' => 'License is already used on another device',
                    ],
                ];
            }

            $license->update([
                'last_login_at' => now(),
                'ip_address' => $ipAddress ?? $license->ip_address,
            ]);

            return [
                'http_status' => 200,
                'body' => [
                    'status' => 'success',
                    'license_status' => License::STATUS_ACTIVE,
                    'message' => 'License is valid',
                    'expires_at' => $license->expires_at?->toIso8601String(),
                ],
            ];
        });

        if ($pendingSecurityAlert !== null) {
            $this->telegram->notifyAdminsSecurityLock(
                $pendingSecurityAlert['license']->fresh(),
                $pendingSecurityAlert['reason'],
                $pendingSecurityAlert['context']
            );
        }

        return $result;
    }

    private function createEnrollment(
        Application $application,
        License $license,
        string $installationUuid,
        string $normalizedPublicKey,
        string $algorithm,
        array $input,
        ?string $ipAddress
    ): DeviceEnrollment {
        return DeviceEnrollment::create([
            'enrollment_id' => 'ENR-' . strtoupper(bin2hex(random_bytes(8))),
            'license_id' => $license->id,
            'application_id' => $application->id,
            'installation_uuid' => $installationUuid,
            'public_key' => $normalizedPublicKey,
            'public_key_fingerprint' => $this->verifier->fingerprint($normalizedPublicKey),
            'key_algorithm' => $algorithm,
            'is_hardware_backed' => (bool) ($input['is_hardware_backed'] ?? false),
            'is_virtual_env' => (bool) ($input['is_virtual_env'] ?? false),
            'android_id' => isset($input['android_id']) ? (string) $input['android_id'] : null,
            'device_model' => isset($input['device_model']) ? (string) $input['device_model'] : null,
            'android_version' => isset($input['android_version']) ? (string) $input['android_version'] : null,
            'app_version' => isset($input['app_version']) ? (string) $input['app_version'] : null,
            'ip_address' => $ipAddress,
            'country' => isset($input['country']) ? (string) $input['country'] : null,
            'isp' => isset($input['isp']) ? (string) $input['isp'] : null,
            'status' => DeviceEnrollment::STATUS_ACTIVE,
            'enrolled_at' => now(),
            'last_verified_at' => now(),
        ]);
    }

    private function triggerSecurityLock(
        Application $application,
        License $license,
        ?ResetRequest $resetRequest,
        string $reason,
        array $input,
        ?string $ipAddress,
        ?string $fallbackUuid = null
    ): array {
        $license->update([
            'status' => License::STATUS_SECURITY_LOCKED,
            'is_banned' => true,
            'ban_reason' => License::SECURITY_LOCKED_MESSAGE,
            'banned_at' => now(),
            'security_locked_at' => now(),
            'security_lock_reason' => $reason,
            'pending_reset_token_hash' => null,
        ]);

        if ($resetRequest) {
            $resetRequest->update([
                'status' => ResetRequest::STATUS_LOCKED,
                'review_note' => trim(($resetRequest->review_note ? $resetRequest->review_note . ' | ' : '') . $reason),
            ]);

            LicenseTransfer::where('reset_request_id', $resetRequest->id)
                ->where('status', LicenseTransfer::STATUS_AWAITING_ACTIVATION)
                ->update(['status' => LicenseTransfer::STATUS_SECURITY_LOCKED]);
        }

        $this->logger->log(
            'SECURITY_LOCK_TRIGGERED',
            $reason,
            $this->deviceLogContext($application, $license, $input, $ipAddress, null, [
                'reset_request_id' => $resetRequest?->id,
            ], $fallbackUuid),
            SecurityLog::SEVERITY_CRITICAL
        );

        return [
            'http_status' => 403,
            'body' => [
                'status' => 'error',
                'code' => License::STATUS_SECURITY_LOCKED,
                'license_status' => License::STATUS_SECURITY_LOCKED,
                'message' => License::SECURITY_LOCKED_MESSAGE,
            ],
        ];
    }

    private function buildSuccessPayload(
        Application $application,
        License $license,
        DeviceEnrollment $enrollment,
        string $message
    ): array {
        $graceHours = max(1, (int) ($application->offline_grace_hours ?? config('services.stark.offline_grace_hours', 24)));
        $signedCore = [
            'license_key' => $license->license_key,
            'license_status' => License::STATUS_ACTIVE,
            'enrollment_id' => $enrollment->enrollment_id,
            'installation_uuid' => $enrollment->installation_uuid,
            'public_key_fingerprint' => $enrollment->public_key_fingerprint,
            'expires_at' => $license->expires_at?->toIso8601String(),
            'offline_grace_until' => now()->addHours($graceHours)->toIso8601String(),
            'server_time' => now()->toIso8601String(),
        ];

        return array_merge([
            'status' => 'success',
            'message' => $message,
            'reset_count' => (int) $license->reset_count,
            'max_resets' => $license->effectiveMaxResets(),
            'remaining_resets' => $license->remainingResets(),
        ], $signedCore, [
            'response_signature' => $this->verifier->signServerResponse($signedCore, $application->secret),
        ]);
    }

    private function deviceLogContext(
        Application $application,
        License $license,
        array $input,
        ?string $ipAddress,
        ?int $enrollmentId = null,
        array $extraContext = [],
        ?string $fallbackUuid = null
    ): array {
        return [
            'application_id' => $application->id,
            'license_id' => $license->id,
            'enrollment_id' => $enrollmentId,
            'actor' => $input['installation_uuid'] ?? $fallbackUuid ?? 'client',
            'installation_uuid' => $input['installation_uuid'] ?? $fallbackUuid,
            'android_id' => $input['android_id'] ?? null,
            'device_model' => $input['device_model'] ?? null,
            'android_version' => $input['android_version'] ?? null,
            'ip_address' => $ipAddress,
            'context' => array_merge([
                'is_virtual_env' => (bool) ($input['is_virtual_env'] ?? false),
                'is_hardware_backed' => (bool) ($input['is_hardware_backed'] ?? false),
                'app_version' => $input['app_version'] ?? null,
            ], $extraContext),
        ];
    }

    private function resolveIp(?string $providedIp, ?string $requestIp): ?string
    {
        if ($providedIp && filter_var(trim($providedIp), FILTER_VALIDATE_IP)) {
            return trim($providedIp);
        }

        return $requestIp;
    }
}
