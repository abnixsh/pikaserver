<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Models\License;
use App\Models\ResetRequest;
use App\Models\SecurityLog;
use App\Models\SystemSetting;
use App\Services\LicenseResetService;
use App\Services\SecurityLoggerService;
use App\Services\TelegramService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

class TelegramWebhookController extends Controller
{
    public function __construct(
        private readonly TelegramService $telegram,
        private readonly LicenseResetService $resetService,
        private readonly SecurityLoggerService $logger
    ) {
    }

    public function handle(Request $request)
    {
        if (!$this->verifyWebhookSecret($request)) {
            $this->logger->log(
                'TELEGRAM_WEBHOOK_FORBIDDEN',
                'Rejected Telegram webhook request with invalid secret token.',
                ['ip_address' => $request->ip()],
                SecurityLog::SEVERITY_WARNING
            );
            return response()->json(['ok' => false, 'message' => 'Forbidden'], 403);
        }

        $update = $request->all();

        if (!empty($update['callback_query'])) {
            $this->handleCallbackQuery($update['callback_query'], $request->ip());
            return response()->json(['ok' => true]);
        }

        if (!empty($update['message']['text'])) {
            $this->handleMessage($update['message'], $request->ip());
        }

        return response()->json(['ok' => true]);
    }

    private function handleCallbackQuery(array $callback, ?string $ipAddress): void
    {
        $callbackId = (string) ($callback['id'] ?? '');
        $data = (string) ($callback['data'] ?? '');
        $from = $callback['from'] ?? [];
        $fromId = (string) ($from['id'] ?? '');
        $fromUsername = isset($from['username']) ? '@' . $from['username'] : "TG:{$fromId}";
        $message = $callback['message'] ?? [];
        $chatId = $message['chat']['id'] ?? $fromId;
        $messageId = (int) ($message['message_id'] ?? 0);

        if (!$this->telegram->isAuthorizedAdmin($fromId)) {
            $this->logger->log(
                'TELEGRAM_UNAUTHORIZED',
                sprintf('Unauthorized Telegram user %s attempted callback "%s".', $fromUsername, $data),
                ['actor' => $fromUsername, 'ip_address' => $ipAddress],
                SecurityLog::SEVERITY_WARNING
            );
            $this->telegram->answerCallbackQuery($callbackId, 'Unauthorized: Admin access only.', true);
            return;
        }

        if (str_starts_with($data, 'reset_approve:')) {
            $requestId = (int) substr($data, strlen('reset_approve:'));
            try {
                $res = $this->resetService->approveReset($requestId, [
                    'telegram_id' => $fromId,
                    'label' => $fromUsername,
                ]);
                $this->telegram->answerCallbackQuery($callbackId, 'Reset approved and one-time token sent.', false);

                if ($messageId > 0) {
                    $license = $res['license'];
                    $updatedText = ($message['text'] ?? "Reset Request #{$requestId}")
                        . "\n\n✅ <b>APPROVED</b> by " . e($fromUsername)
                        . "\n🔑 Token: <code>" . e($res['plain_token']) . "</code>"
                        . "\n📊 Resets: {$license->reset_count}/{$license->effectiveMaxResets()}";
                    $this->telegram->editMessageText($chatId, $messageId, $updatedText, ['inline_keyboard' => []], $license->application?->user_id);
                }
            } catch (RuntimeException $e) {
                $this->telegram->answerCallbackQuery($callbackId, $e->getMessage(), true);
            }
            return;
        }

        if (str_starts_with($data, 'reset_reject:')) {
            $requestId = (int) substr($data, strlen('reset_reject:'));
            try {
                $resetReq = $this->resetService->rejectReset($requestId, [
                    'telegram_id' => $fromId,
                    'label' => $fromUsername,
                ], 'Rejected via Telegram');
                $this->telegram->answerCallbackQuery($callbackId, 'Reset request rejected.', false);

                if ($messageId > 0) {
                    $updatedText = ($message['text'] ?? "Reset Request #{$requestId}")
                        . "\n\n❌ <b>REJECTED</b> by " . e($fromUsername);
                    $this->telegram->editMessageText($chatId, $messageId, $updatedText, ['inline_keyboard' => []], $resetReq->application?->user_id);
                }
            } catch (RuntimeException $e) {
                $this->telegram->answerCallbackQuery($callbackId, $e->getMessage(), true);
            }
            return;
        }

        if (str_starts_with($data, 'license_ban:')) {
            $licenseId = (int) substr($data, strlen('license_ban:'));
            try {
                $license = $this->resetService->permanentlyBanLicense($licenseId, $fromUsername, 'Banned via Telegram admin action');
                $this->telegram->answerCallbackQuery($callbackId, 'License permanently banned.', false);

                if ($messageId > 0) {
                    $updatedText = ($message['text'] ?? "License #{$licenseId}")
                        . "\n\n🚫 <b>PERMANENTLY BANNED</b> by " . e($fromUsername);
                    $this->telegram->editMessageText($chatId, $messageId, $updatedText, ['inline_keyboard' => []], $license->application?->user_id);
                }
            } catch (RuntimeException $e) {
                $this->telegram->answerCallbackQuery($callbackId, $e->getMessage(), true);
            }
        }
    }

    private function handleMessage(array $message, ?string $ipAddress): void
    {
        $text = trim((string) ($message['text'] ?? ''));
        $chatId = (string) ($message['chat']['id'] ?? '');
        $from = $message['from'] ?? [];
        $fromId = (string) ($from['id'] ?? '');
        $fromUsername = isset($from['username']) ? '@' . $from['username'] : "TG:{$fromId}";

        if ($chatId === '' || $text === '' || !str_starts_with($text, '/')) {
            return;
        }

        $parts = preg_split('/\s+/', $text, 3);
        $rawCommand = strtolower((string) ($parts[0] ?? ''));
        $command = explode('@', $rawCommand)[0];
        $arg1 = trim((string) ($parts[1] ?? ''));
        $arg2 = trim((string) ($parts[2] ?? ''));

        if ($command === '/start' || $command === '/help') {
            $isAdmin = $this->telegram->isAuthorizedAdmin($fromId);
            $help = "<b>🔐 Stark License Reset Bot</b>\n\n"
                . "<b>Customer Commands:</b>\n"
                . "• <code>/status LICENSE_KEY</code> — Check license status & resets remaining\n"
                . "• <code>/reset LICENSE_KEY [reason]</code> — Submit device reset request (requires admin approval)\n\n"
                . "Support: " . e(config('services.stark.admin_contact', '@ImSergioMoreio'));

            if ($isAdmin) {
                $help .= "\n\n<b>Admin Commands:</b>\n"
                    . "• <code>/pending</code> — View pending reset requests\n"
                    . "• <code>/key LICENSE_KEY</code> — Inspect full device & security info\n"
                    . "• <code>/unlock LICENSE_KEY [reset|unbind]</code> — Unlock SECURITY_LOCKED key\n"
                    . "• <code>/ban LICENSE_KEY [reason]</code> — Permanently ban a key\n"
                    . "• <code>/unban LICENSE_KEY</code> — Unban a key";
            }

            $this->telegram->sendMessage($chatId, $help);
            return;
        }

        if ($command === '/status') {
            if ($arg1 === '') {
                $this->telegram->sendMessage($chatId, 'Usage: <code>/status LICENSE_KEY</code>');
                return;
            }

            $license = License::with('application')->where('license_key', $arg1)->first();
            if (!$license) {
                $this->telegram->sendMessage($chatId, '❌ License key not found.');
                return;
            }

            $status = $license->effectiveStatus();
            if ($status === License::STATUS_SECURITY_LOCKED) {
                $this->telegram->sendMessage($chatId, "🚨 <b>Status: SECURITY_LOCKED</b>\n\n" . e(License::SECURITY_LOCKED_MESSAGE));
                return;
            }

            $msg = "<b>🔑 License Status</b>\n"
                . "<b>Key:</b> <code>" . e($license->license_key) . "</code>\n"
                . "<b>Status:</b> <code>{$status}</code>\n"
                . "<b>Resets Used:</b> {$license->reset_count} / {$license->effectiveMaxResets()}\n"
                . "<b>Expires:</b> " . ($license->expires_at ? $license->expires_at->format('Y-m-d H:i UTC') : 'Lifetime');
            $this->telegram->sendMessage($chatId, $msg, null, $license->application?->user_id);
            return;
        }

        if ($command === '/reset') {
            if ($arg1 === '') {
                $this->telegram->sendMessage($chatId, 'Usage: <code>/reset LICENSE_KEY [reason]</code>');
                return;
            }

            $license = License::with('application')->where('license_key', $arg1)->first();
            if (!$license) {
                $this->telegram->sendMessage($chatId, '❌ License key not found.');
                return;
            }

            try {
                $targetUuid = null;
                $reason = $arg2 !== '' ? $arg2 : 'Customer requested device reset via Telegram';
                if (preg_match('/uuid:([A-Za-z0-9\-_]{8,128})/i', $reason, $matches)) {
                    $targetUuid = $matches[1];
                }

                $resetReq = $this->resetService->createResetRequest($license, [
                    'source' => 'TELEGRAM',
                    'requester_telegram_id' => $fromId,
                    'requester_telegram_username' => $from['username'] ?? null,
                    'requester_chat_id' => $chatId,
                    'reason' => $reason,
                    'target_installation_uuid' => $targetUuid,
                    'ip_address' => $ipAddress,
                ]);

                $this->telegram->sendMessage(
                    $chatId,
                    "⏳ <b>Reset Request #{$resetReq->id} Submitted</b>\n"
                    . "Your request is awaiting administrator approval. Once approved, you will receive a one-time reset token here.",
                    null,
                    $license->application?->user_id
                );
            } catch (RuntimeException $e) {
                $this->telegram->sendMessage($chatId, '❌ ' . e($e->getMessage()), null, $license->application?->user_id);
            }
            return;
        }

        // Admin-only commands below
        if (!in_array($command, ['/pending', '/key', '/unlock', '/ban', '/unban'], true)) {
            return;
        }

        if (!$this->telegram->isAuthorizedAdmin($fromId)) {
            $this->logger->log(
                'TELEGRAM_UNAUTHORIZED',
                sprintf('Unauthorized Telegram user %s ran admin command "%s".', $fromUsername, $command),
                ['actor' => $fromUsername, 'ip_address' => $ipAddress],
                SecurityLog::SEVERITY_WARNING
            );
            $this->telegram->sendMessage($chatId, '⛔ Unauthorized: Admin access only.');
            return;
        }

        if ($command === '/pending') {
            $pending = ResetRequest::with('license', 'application')
                ->where('status', ResetRequest::STATUS_PENDING)
                ->latest('id')
                ->limit(10)
                ->get();

            if ($pending->isEmpty()) {
                $this->telegram->sendMessage($chatId, '✅ No pending reset requests.');
                return;
            }

            foreach ($pending as $req) {
                $textOut = "<b>⏳ Pending Reset #{$req->id}</b>\n"
                    . "<b>App:</b> " . e($req->application?->name ?? '-') . "\n"
                    . "<b>Key:</b> <code>" . e($req->license?->license_key ?? '-') . "</code>\n"
                    . "<b>Requester:</b> " . e($req->requester_telegram_username ? '@' . $req->requester_telegram_username : ($req->requester_telegram_id ?? $req->source)) . "\n"
                    . "<b>Reason:</b> " . e($req->reason ?: '-');

                $keyboard = [
                    'inline_keyboard' => [
                        [
                            ['text' => '✅ Approve', 'callback_data' => "reset_approve:{$req->id}"],
                            ['text' => '❌ Reject', 'callback_data' => "reset_reject:{$req->id}"],
                        ],
                    ],
                ];
                $this->telegram->sendMessage($chatId, $textOut, $keyboard, $req->application?->user_id);
            }
            return;
        }

        if ($arg1 === '') {
            $this->telegram->sendMessage($chatId, "Usage: <code>{$command} LICENSE_KEY</code>");
            return;
        }

        $license = License::with('application', 'activeEnrollment')->where('license_key', $arg1)->first();
        if (!$license) {
            $this->telegram->sendMessage($chatId, '❌ License not found.');
            return;
        }

        if ($command === '/key') {
            $enr = $license->activeEnrollment;
            $info = "<b>🔍 License Inspection</b>\n"
                . "<b>App:</b> " . e($license->application?->name ?? '-') . "\n"
                . "<b>Key:</b> <code>" . e($license->license_key) . "</code>\n"
                . "<b>Status:</b> <code>{$license->effectiveStatus()}</code>\n"
                . "<b>Resets:</b> {$license->reset_count} / {$license->effectiveMaxResets()}\n"
                . "<b>Last Login:</b> " . ($license->last_login_at ? $license->last_login_at->format('Y-m-d H:i UTC') : 'Never') . "\n";

            if ($enr) {
                $info .= "\n<b>Active Device:</b>\n"
                    . "• Enrollment: <code>" . e($enr->enrollment_id) . "</code>\n"
                    . "• UUID: <code>" . e($enr->installation_uuid) . "</code>\n"
                    . "• Model: " . e($enr->device_model ?: 'Unknown') . " (Android " . e($enr->android_version ?: '?') . ")\n"
                    . "• Virtual Env: " . ($enr->is_virtual_env ? 'Yes' : 'No') . "\n"
                    . "• Android ID (supp.): <code>" . e($enr->android_id ?: 'N/A') . "</code>";
            }

            if ($license->security_lock_reason) {
                $info .= "\n\n<b>🚨 Lock Reason:</b> " . e($license->security_lock_reason);
            }

            $this->telegram->sendMessage($chatId, $info, null, $license->application?->user_id);
            return;
        }

        if ($command === '/unlock') {
            $mode = strtolower($arg2) === 'reset' ? 'RESET_PENDING' : 'UNBOUND';
            try {
                $res = $this->resetService->unlockSecurityLockedLicense(
                    $license->id,
                    (int) ($license->application?->user_id ?? 0),
                    $fromUsername,
                    $mode,
                    'Unlocked via Telegram admin command'
                );

                $msg = "🔓 <b>License Unlocked</b>\n<b>Key:</b> <code>" . e($license->license_key) . "</code>\n<b>New Status:</b> <code>{$res['license']->status}</code>";
                if (!empty($res['plain_token'])) {
                    $msg .= "\n<b>One-Time Reset Token:</b> <code>" . e($res['plain_token']) . "</code>";
                }
                $this->telegram->sendMessage($chatId, $msg, null, $license->application?->user_id);
            } catch (RuntimeException $e) {
                $this->telegram->sendMessage($chatId, '❌ ' . e($e->getMessage()), null, $license->application?->user_id);
            }
            return;
        }

        if ($command === '/ban') {
            $this->resetService->permanentlyBanLicense($license->id, $fromUsername, $arg2 ?: 'Banned via Telegram admin command');
            $this->telegram->sendMessage($chatId, "🚫 License <code>" . e($license->license_key) . "</code> permanently banned.", null, $license->application?->user_id);
            return;
        }

        if ($command === '/unban') {
            $updated = $this->resetService->unbanLicense($license->id, $fromUsername);
            $this->telegram->sendMessage($chatId, "✅ License <code>" . e($license->license_key) . "</code> unbanned (status: <code>{$updated->status}</code>).", null, $license->application?->user_id);
        }
    }

    private function verifyWebhookSecret(Request $request): bool
    {
        $secrets = [];

        $envSecret = config('services.telegram.webhook_secret');
        if (is_string($envSecret) && trim($envSecret) !== '') {
            $secrets[] = trim($envSecret);
        }

        $dbSecrets = SystemSetting::where('key', 'telegram_webhook_secret')->get();
        foreach ($dbSecrets as $row) {
            if ($row->value === null || $row->value === '') {
                continue;
            }
            try {
                $val = $row->is_encrypted ? Crypt::decryptString($row->value) : $row->value;
                if (trim($val) !== '') {
                    $secrets[] = trim($val);
                }
            } catch (DecryptException) {
                continue;
            }
        }

        if (empty($secrets)) {
            return true;
        }

        $header = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');
        if ($header === '') {
            return false;
        }

        foreach ($secrets as $expected) {
            if (hash_equals($expected, $header)) {
                return true;
            }
        }

        return false;
    }
}
