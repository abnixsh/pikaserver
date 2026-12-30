<div>
    @include('components.helper.alert')
    <form class="row g-3" wire:submit.prevent="createLicense">
        <div class="col-12">
            <label for="license_key" class="form-label">License Key Pattern</label>
            <div class="input-group">
                <input type="text" class="form-control @error('license_key') is-invalid @enderror" id="license_key"
                    placeholder="STARK-XXXX-XXXX" wire:model.live.debounce.250ms="license_key">
                <input type="number" class="form-control" style="max-width: 95px;" min="1" max="500"
                    id="license_quantity" title="Quantity" wire:model.live.debounce.250ms="license_quantity">
                @error('license_key')
                    <div class="invalid-feedback">
                        {{ $message }}
                    </div>
                @enderror
            </div>
            <div class="form-text">Use <code>X</code> placeholders for random characters (e.g. <code>STARK-XXXX-XXXX</code>).</div>
        </div>
        <div class="col-md-7">
            <label class="form-label">Expires At (leave blank for Lifetime)</label>
            <input type="date" class="form-control @error('expires_at') is-invalid @enderror"
                wire:model.live.debounce.250ms="expires_at">
            @error('expires_at')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror
        </div>
        <div class="col-md-5">
            <label class="form-label">Max Resets (optional)</label>
            <input type="number" class="form-control @error('max_resets') is-invalid @enderror"
                min="0" max="100" placeholder="App default ({{ $application->default_max_resets ?? 3 }})"
                wire:model.live.debounce.250ms="max_resets">
            @error('max_resets')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror
        </div>
        <div class="col-12">
            <div class="d-grid">
                <button type="submit" class="btn btn-outline-primary">Create License(s)</button>
            </div>
        </div>
    </form>
</div>
