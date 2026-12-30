<?php

namespace App\Services;

use App\Models\License;
use App\Models\ResetRequest;
use Illuminate\Support\Facades\Http;

class TelegramService
{
    public function __construct(
        private readonly SettingsService $settings
    ) {
    }

    public function isAuthorizedAdmin(string $telegramUserId, ?int $ownerUserId = null): bool
    {
        $telegramUserId = trim($telegramUserId);
        if ($telegramUserId === '') {
            return false;
        }

        if ($ownerUserId !== null) {
            $config = $this->settings->getTelegramConfig($ownerUserId);
            if (in_array($telegramUserId, $config['admin_ids'], true)) {
                return true;
            }
        }

        return in_array($telegramUserId, $this->settings->getAllAuthorizedTelegramAdminIds(), true);
    }

    public function sendMessage(
        string|int $chatId,
        string $text,
        ?array $replyMarkup = null,
        ?int $ownerUserId = null,
        string $parseMode = 'HTML'
    ): ?array {
        $config = $this->settings->getTelegramConfig($ownerUserId);
        $token = $config['bot_token'];
        if (!$token) {
            return null;
        }

        $payload = [
            'chat_id' => (string) $chatId,
            'text' => $text,
            'parse_mode' => $parseMode,
            'disable_web_page_preview' => true,
        ];

        if ($replyMarkup !== null) {
            $payload['reply_markup'] = json_encode($replyMarkup);
        }

        try {
            $response = Http::timeout(8)->post("https://api.telegram.org/bot{$token}/sendMessage", $payload);
            return $response->json();
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }

    public function editMessageText(
        string|int $chatId,
        int $messageId,
        string $text,
        ?array $replyMarkup = null,
        ?int $ownerUserId = null,
        string $parseMode = 'HTML'
    ): ?array {
        $config = $this->settings->getTelegramConfig($ownerUserId);
        $token = $config['bot_token'];
        if (!$token) {
            return null;
        }

        $payload = [
            'chat_id' => (string) $chatId,
            'message_id' => $messageId,
            'text' => $text,
            'parse_mode' => $parseMode,
        ];

        if ($replyMarkup !== null) {
            $payload['reply_markup'] = json_encode($replyMarkup);
        }

        try {
            $response = Http::timeout(8)->post("https://api.telegram.org/bot{$token}/editMessageText", $payload);
            return $response->json();
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }

    public function answerCallbackQuery(string $callbackQueryId, string $text = '', bool $showAlert = false, ?int $ownerUserId = null): void
    {
        $config = $this->settings->getTelegramConfig($ownerUserId);
        $token = $config['bot_token'];
        if (!$token) {
            return;
        }

        try {
            Http::timeout(5)->post("https://api.telegram.org/bot{$token}/answerCallbackQuery", [
                'callback_query_id' => $callbackQueryId,
                'text' => $text,
                'show_alert' => $showAlert,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function setWebhook(string $webhookUrl, ?string $secretToken = null, ?int $ownerUserId = null): array
    {
        $config = $this->settings->getTelegramConfig($ownerUserId);
        $token = $config['bot_token'];
        if (!$token) {
            return ['ok' => false, 'description' => 'Telegram Bot Token is not configured.'];
        }

        $payload = [
            'url' => $webhookUrl,
            'allowed_updates' => ['message', 'callback_query'],
        ];

        $effectiveSecret = $secretToken ?: $config['webhook_secret'];
        if ($effectiveSecret) {
            $payload['secret_token'] = $effectiveSecret;
        }

        try {
            $response = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/setWebhook", $payload);
            return $response->json() ?? ['ok' => false, 'description' => 'Empty response from Telegram API.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }

    public function getWebhookInfo(?int $ownerUserId = null): array
    {
        $config = $this->settings->getTelegramConfig($ownerUserId);
        $token = $config['bot_token'];
        if (!$token) {
            return ['ok' => false, 'description' => 'Telegram Bot Token is not configured.'];
        }

        try {
            $response = Http::timeout(10)->get("https://api.telegram.org/bot{$token}/getWebhookInfo");
            return $response->json() ?? ['ok' => false, 'description' => 'Empty response from Telegram API.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }

    public function notifyAdminsNewResetRequest(ResetRequest $resetRequest, License $license): void
    {
        $license->loadMissing('application', 'activeEnrollment');
        $ownerId = $license->application?->user_id;
        $config = $this->settings->getTelegramConfig($ownerId);
        if (!$config['bot_token']) {
            return;
        }

        $targets = $this->resolveAdminTargets($config);
        if (empty($targets)) {
            return;
        }

        $enrollment = $license->activeEnrollment;
        $deviceInfo = $enrollment
            ? sprintf(
                "%s (Android %s)%s | ENR: <code>%s</code>",
                e($enrollment->device_model ?: 'Unknown Model'),
                e($enrollment->android_version ?: '?'),
                $enrollment->is_virtual_env ? ' [VirtualEnv]' : '',
                e($enrollment->enrollment_id)
            )
            : 'Unbound / Legacy';

        $requester = $resetRequest->requester_telegram_username
            ? '@' . ltrim($resetRequest->requester_telegram_username, '@') . " (ID: <code>{$resetRequest->requester_telegram_id}</code>)"
            : ($resetRequest->requester_telegram_id ? "ID: <code>{$resetRequest->requester_telegram_id}</code>" : e($resetRequest->source));

        $text = "<b>🔄 License Reset Request #{$resetRequest->id}</b>\n"
            . "<b>App:</b> " . e($license->application?->name ?? '-') . "\n"
            . "<b>Key:</b> <code>" . e($license->license_key) . "</code>\n"
            . "<b>Resets Used:</b> {$license->reset_count} / {$license->effectiveMaxResets()}\n"
            . "<b>Current Device:</b> {$deviceInfo}\n"
            . "<b>Requester:</b> {$requester}\n"
            . ($resetRequest->target_installation_uuid ? "<b>Target UUID:</b> <code>" . e($resetRequest->target_installation_uuid) . "</code>\n" : '')
            . ($resetRequest->reason ? "<b>Reason:</b> " . e($resetRequest->reason) . "\n" : '');

        $keyboard = [
            'inline_keyboard' => [
                [
                    ['text' => '✅ Approve Reset', 'callback_data' => "reset_approve:{$resetRequest->id}"],
                    ['text' => '❌ Reject', 'callback_data' => "reset_reject:{$resetRequest->id}"],
                ],
                [
                    ['text' => '🚫 Ban License', 'callback_data' => "license_ban:{$license->id}"],
                ],
            ],
        ];

        foreach ($targets as $chatId) {
            $this->sendMessage($chatId, $text, $keyboard, $ownerId);
        }
    }

    public function notifyAdminsSecurityLock(License $license, string $reason, array $deviceContext = []): void
    {
        $license->loadMissing('application');
        $ownerId = $license->application?->user_id;
        $config = $this->settings->getTelegramConfig($ownerId);
        if (!$config['bot_token']) {
            return;
        }

        $targets = $this->resolveAdminTargets($config);
        if (empty($targets)) {
            return;
        }

        $text = "<b>🚨 SECURITY LOCK TRIGGERED</b>\n"
            . "<b>App:</b> " . e($license->application?->name ?? '-') . "\n"
            . "<b>Key:</b> <code>" . e($license->license_key) . "</code>\n"
            . "<b>Status:</b> <code>SECURITY_LOCKED</code>\n"
            . "<b>Reason:</b> " . e($reason) . "\n"
            . "<b>Offender UUID:</b> <code>" . e($deviceContext['installation_uuid'] ?? 'N/A') . "</code>\n"
            . "<b>Model / OS:</b> " . e(($deviceContext['device_model'] ?? 'Unknown') . ' / ' . ($deviceContext['android_version'] ?? '?')) . "\n"
            . "<b>IP:</b> <code>" . e($deviceContext['ip_address'] ?? 'N/A') . "</code>";

        foreach ($targets as $chatId) {
            $this->sendMessage($chatId, $text, null, $ownerId);
        }
    }

    public function notifyRequesterApproved(ResetRequest $resetRequest, License $license, string $plainToken): void
    {
        if (!$resetRequest->requester_chat_id) {
            return;
        }

        $license->loadMissing('application');
        $ownerId = $license->application?->user_id;

        $expiresText = $resetRequest->expires_at
            ? $resetRequest->expires_at->format('Y-m-d H:i UTC')
            : '24 hours';

        $text = "<b>✅ License Reset Approved</b>\n\n"
            . "<b>Key:</b> <code>" . e($license->license_key) . "</code>\n"
            . "<b>One-Time Reset Token:</b>\n<code>" . e($plainToken) . "</code>\n\n"
            . "<b>Valid Until:</b> {$expiresText}\n"
            . "<b>⚠️ Important:</b> Use this token ONLY on your authorized device. "
            . "If any other unauthorized device attempts to activate this key, it will be automatically <b>SECURITY_LOCKED</b>.";

        $this->sendMessage($resetRequest->requester_chat_id, $text, null, $ownerId);
    }

    public function notifyRequesterRejected(ResetRequest $resetRequest, License $license, ?string $note = null): void
    {
        if (!$resetRequest->requester_chat_id) {
            return;
        }

        $license->loadMissing('application');
        $ownerId = $license->application?->user_id;
        $adminContact = $this->settings->getTelegramConfig($ownerId)['admin_username'];

        $text = "<b>❌ License Reset Rejected</b>\n\n"
            . "<b>Key:</b> <code>" . e($license->license_key) . "</code>\n"
            . ($note ? "<b>Note:</b> " . e($note) . "\n" : '')
            . "Contact admin: " . e($adminContact);

        $this->sendMessage($resetRequest->requester_chat_id, $text, null, $ownerId);
    }

    private function resolveAdminTargets(array $config): array
    {
        $targets = [];
        if (!empty($config['admin_chat_id'])) {
            $targets[] = $config['admin_chat_id'];
        }
        foreach ($config['admin_ids'] as $id) {
            $targets[] = $id;
        }

        return array_values(array_unique(array_filter($targets)));
    }
}
