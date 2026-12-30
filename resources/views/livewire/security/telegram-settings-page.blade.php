<div>
    @include('components.helper.alert')

    <div class="row justify-content-center">
        <div class="col-12 col-xl-8">
            <div class="card rounded-4 mb-4">
                <div class="card-header">
                    <h6 class="mb-0"><i class="fa-brands fa-telegram"></i> Telegram Reset Bot &amp; Admin Webhook Settings</h6>
                </div>
                <div class="card-body">
                    <div class="alert alert-info border-0 small">
                        <strong>Hostinger Webhook Endpoint:</strong> <code>{{ $webhookUrl }}</code><br>
                        Uses standard HTTPS webhooks (no background worker/daemon required on Hostinger shared hosting).
                    </div>

                    <form class="row g-3" wire:submit.prevent="save">
                        <div class="col-12">
                            <label class="form-label">Telegram Bot Token (from @BotFather)</label>
                            <input type="password" class="form-control" placeholder="123456:ABC-DEF..." wire:model="bot_token">
                        </div>

                        <div class="col-12">
                            <label class="form-label">Webhook Secret Token</label>
                            <div class="input-group">
                                <input type="text" class="form-control" placeholder="Random secret header verification token" wire:model="webhook_secret">
                                <button type="button" class="btn btn-outline-secondary" wire:click="generateWebhookSecret">Generate</button>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Authorized Admin Telegram User IDs (comma-separated)</label>
                            <input type="text" class="form-control" placeholder="e.g. 123456789, 987654321" wire:model="admin_ids">
                            <div class="form-text">Only these Telegram user IDs can approve/reject resets or run admin commands.</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Admin Alert Chat / Group ID (optional)</label>
                            <input type="text" class="form-control" placeholder="Defaults to Admin User IDs" wire:model="admin_chat_id">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Support Admin Username</label>
                            <input type="text" class="form-control" wire:model="admin_username">
                        </div>

                        <div class="col-12 d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary">Save Settings</button>
                            <button type="button" class="btn btn-success" wire:click="registerWebhook">Save &amp; Register Webhook</button>
                            <button type="button" class="btn btn-outline-info" wire:click="checkWebhook">Check Webhook Status</button>
                            <button type="button" class="btn btn-outline-warning" wire:click="testAdminNotification">Send Test Alert</button>
                        </div>
                    </form>

                    @if ($webhookStatus)
                        <hr>
                        <h6 class="small fw-bold">Telegram API Response:</h6>
                        <pre class="bg-dark p-3 rounded small mb-0">{{ json_encode($webhookStatus, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
