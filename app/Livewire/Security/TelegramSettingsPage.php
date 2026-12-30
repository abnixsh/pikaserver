<?php

namespace App\Livewire\Security;

use App\Services\SettingsService;
use App\Services\TelegramService;
use Livewire\Component;

class TelegramSettingsPage extends Component
{
    public string $bot_token = '';
    public string $webhook_secret = '';
    public string $admin_ids = '';
    public string $admin_chat_id = '';
    public string $admin_username = '@ImSergioMoreio';
    public string $webhookUrl = '';
    public ?array $webhookStatus = null;

    public function mount(SettingsService $settings): void
    {
        $config = $settings->getTelegramConfig((int) auth()->id());
        $this->bot_token = (string) ($config['bot_token'] ?? '');
        $this->webhook_secret = (string) ($config['webhook_secret'] ?? '');
        $this->admin_ids = implode(', ', $config['admin_ids'] ?? []);
        $this->admin_chat_id = (string) ($config['admin_chat_id'] ?? '');
        $this->admin_username = (string) ($config['admin_username'] ?? '@ImSergioMoreio');
        $this->webhookUrl = url('/api/telegram/webhook');
    }

    public function generateWebhookSecret(): void
    {
        $this->webhook_secret = bin2hex(random_bytes(16));
    }

    public function save(SettingsService $settings): void
    {
        $this->validate([
            'bot_token' => 'nullable|string|max:255',
            'webhook_secret' => 'nullable|string|max:128',
            'admin_ids' => 'nullable|string|max:500',
            'admin_chat_id' => 'nullable|string|max:64',
            'admin_username' => 'required|string|max:64',
        ]);

        $userId = (int) auth()->id();
        $settings->set('telegram_bot_token', trim($this->bot_token), $userId, true);
        $settings->set('telegram_webhook_secret', trim($this->webhook_secret), $userId, true);
        $settings->set('telegram_admin_ids', trim($this->admin_ids), $userId, false);
        $settings->set('telegram_admin_chat_id', trim($this->admin_chat_id), $userId, false);
        $settings->set('telegram_admin_username', trim($this->admin_username), $userId, false);

        session()->flash('success', 'Telegram settings saved securely.');
    }

    public function registerWebhook(SettingsService $settings, TelegramService $telegram): void
    {
        $this->save($settings);
        $res = $telegram->setWebhook(
            $this->webhookUrl,
            trim($this->webhook_secret) ?: null,
            (int) auth()->id()
        );

        $this->webhookStatus = $res;
        if (!empty($res['ok'])) {
            session()->flash('success', 'Telegram webhook registered successfully!');
        } else {
            session()->flash('error', 'Failed to set webhook: ' . ($res['description'] ?? 'Unknown error'));
        }
    }

    public function checkWebhook(TelegramService $telegram): void
    {
        $this->webhookStatus = $telegram->getWebhookInfo((int) auth()->id());
    }

    public function testAdminNotification(TelegramService $telegram, SettingsService $settings): void
    {
        $config = $settings->getTelegramConfig((int) auth()->id());
        $target = $config['admin_chat_id'] ?: ($config['admin_ids'][0] ?? null);
        if (!$target) {
            session()->flash('error', 'Configure at least one Admin Telegram ID or Admin Chat ID first.');
            return;
        }

        $res = $telegram->sendMessage(
            $target,
            "<b>✅ Stark License System Connected</b>\nTest notification from " . e(config('app.url')),
            null,
            (int) auth()->id()
        );

        if (!empty($res['ok'])) {
            session()->flash('success', 'Test Telegram message sent successfully!');
        } else {
            session()->flash('error', 'Failed to send test message. Check Bot Token and Admin ID (remember to /start the bot first).');
        }
    }

    public function render()
    {
        return view('livewire.security.telegram-settings-page');
    }
}
