<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class SettingsService
{
    public function get(string $key, mixed $default = null, ?int $userId = null): mixed
    {
        $row = null;

        if ($userId !== null) {
            $row = SystemSetting::where('user_id', $userId)->where('key', $key)->first();
        }

        if (!$row) {
            $row = SystemSetting::whereNull('user_id')->where('key', $key)->first();
        }

        if (!$row || $row->value === null || $row->value === '') {
            return $default;
        }

        if ($row->is_encrypted) {
            try {
                return Crypt::decryptString($row->value);
            } catch (DecryptException) {
                return $default;
            }
        }

        return $row->value;
    }

    public function set(string $key, mixed $value, ?int $userId = null, bool $encrypt = false): void
    {
        $stringValue = $value === null ? null : (string) $value;
        $storedValue = ($encrypt && $stringValue !== null && $stringValue !== '')
            ? Crypt::encryptString($stringValue)
            : $stringValue;

        SystemSetting::updateOrCreate(
            ['user_id' => $userId, 'key' => $key],
            ['value' => $storedValue, 'is_encrypted' => $encrypt]
        );
    }

    /**
     * Resolve effective Telegram configuration (DB settings override .env defaults).
     */
    public function getTelegramConfig(?int $ownerUserId = null): array
    {
        $botToken = $this->get('telegram_bot_token', config('services.telegram.bot_token'), $ownerUserId);
        $webhookSecret = $this->get('telegram_webhook_secret', config('services.telegram.webhook_secret'), $ownerUserId);
        $adminIdsRaw = (string) $this->get('telegram_admin_ids', config('services.telegram.admin_ids', ''), $ownerUserId);
        $adminChatId = $this->get('telegram_admin_chat_id', config('services.telegram.admin_chat_id'), $ownerUserId);
        $adminUsername = (string) $this->get('telegram_admin_username', config('services.telegram.admin_username', '@ImSergioMoreio'), $ownerUserId);

        $adminIds = array_values(array_filter(array_map(
            static fn (string $id): string => trim($id),
            explode(',', $adminIdsRaw)
        ), static fn (string $id): bool => $id !== ''));

        return [
            'bot_token' => $botToken ? trim((string) $botToken) : null,
            'webhook_secret' => $webhookSecret ? trim((string) $webhookSecret) : null,
            'admin_ids' => $adminIds,
            'admin_chat_id' => $adminChatId ? trim((string) $adminChatId) : null,
            'admin_username' => $adminUsername !== '' ? $adminUsername : '@ImSergioMoreio',
        ];
    }

    /**
     * Collect all distinct authorized Telegram admin IDs across env and DB settings
     * (used by webhook when inspecting incoming commands before knowing owner scope).
     */
    public function getAllAuthorizedTelegramAdminIds(): array
    {
        $ids = [];
        $envRaw = (string) config('services.telegram.admin_ids', '');
        foreach (explode(',', $envRaw) as $id) {
            $trimmed = trim($id);
            if ($trimmed !== '') {
                $ids[] = $trimmed;
            }
        }

        $rows = SystemSetting::where('key', 'telegram_admin_ids')->get();
        foreach ($rows as $row) {
            foreach (explode(',', (string) $row->value) as $id) {
                $trimmed = trim($id);
                if ($trimmed !== '') {
                    $ids[] = $trimmed;
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
