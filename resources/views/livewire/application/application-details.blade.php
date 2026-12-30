<div>
    @include('components.helper.alert')
    <div class="card mb-3">
        <div class="card-header">
            <h6 class="mb-0">Application API Credentials &amp; Security Policy</h6>
        </div>
        <div class="card-body">
            <div class="row g-2 mb-3">
                <div class="col-md-4">
                    <label for="name" class="form-label">Name</label>
                    <input type="text" class="form-control" id="name" wire:model="name" @readonly(true)>
                </div>
                <div class="col-md-5">
                    <label for="secret" class="form-label">Secret</label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="secret" wire:model="secret" @readonly(true)>
                        <button type="button" class="btn btn-outline-warning" wire:click="regenerateSecret"
                            onclick="return confirm('Rotate API secret? Existing client apps must use the new secret.')">Rotate</button>
                    </div>
                </div>
                <div class="col-md-3">
                    <label for="owner_id" class="form-label">Owner ID</label>
                    <input type="text" class="form-control" id="owner_id" wire:model="owner_id" @readonly(true)>
                </div>
            </div>

            <form class="row g-2 align-items-end" wire:submit.prevent="saveSettings">
                <div class="col-6 col-md-3">
                    <label class="form-label small">Default Max Resets</label>
                    <input type="number" class="form-control form-control-sm" min="0" max="100" wire:model="default_max_resets">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small">Reset Token TTL (h)</label>
                    <input type="number" class="form-control form-control-sm" min="1" max="720" wire:model="reset_token_ttl_hours">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small">Offline Grace (h)</label>
                    <input type="number" class="form-control form-control-sm" min="1" max="720" wire:model="offline_grace_hours">
                </div>
                <div class="col-6 col-md-3">
                    <div class="form-check form-switch mb-1">
                        <input class="form-check-input" type="checkbox" id="appActive" wire:model="is_active">
                        <label class="form-check-label small" for="appActive">App Active</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="lockMismatch" wire:model="lock_on_device_mismatch">
                        <label class="form-check-label small" for="lockMismatch">Auto-Lock Mismatch</label>
                    </div>
                </div>
                <div class="col-12 mt-2">
                    <button type="submit" class="btn btn-sm btn-primary">Save Security Settings</button>
                </div>
            </form>
        </div>
    </div>
</div>
