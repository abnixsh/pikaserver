<div>
    @include('components.helper.alert')

    @if ($issuedToken)
        <div class="alert alert-warning border-0">
            <strong>One-Time Reset Token for <code>{{ $issuedTokenKey }}</code>:</strong>
            <code class="fs-6 ms-2">{{ $issuedToken }}</code>
            <div class="small mt-1">Deliver this token only to the authorized customer. Any other device attempting activation will trigger <code>SECURITY_LOCKED</code>.</div>
        </div>
    @endif

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="mb-0">Licenses</h6>
            <div class="d-flex flex-wrap gap-2">
                <input type="text" class="form-control form-control-sm" style="width: 220px;"
                    placeholder="Search key or enrollment..." wire:model.live.debounce.300ms="search">
                <select class="form-select form-select-sm" style="width: 175px;" wire:model.live="statusFilter">
                    <option value="ALL">All Statuses</option>
                    <option value="UNBOUND">UNBOUND</option>
                    <option value="ACTIVE">ACTIVE</option>
                    <option value="RESET_PENDING">RESET_PENDING</option>
                    <option value="SECURITY_LOCKED">SECURITY_LOCKED</option>
                    <option value="BANNED">BANNED</option>
                </select>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle" style="width:100%">
                    <thead>
                        <tr>
                            <th>License</th>
                            <th>Status</th>
                            <th>Enrolled Device</th>
                            <th>Resets</th>
                            <th>Expires At</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($licenses as $license)
                            @php
                                $status = $license->effectiveStatus();
                                $enr = $license->activeEnrollment;
                            @endphp
                            <tr>
                                <td>
                                    <code>{{ $license->license_key }}</code>
                                </td>
                                <td>
                                    @if ($status === 'ACTIVE')
                                        <span class="badge bg-success">ACTIVE</span>
                                    @elseif ($status === 'UNBOUND')
                                        <span class="badge bg-secondary">UNBOUND</span>
                                    @elseif ($status === 'RESET_PENDING')
                                        <span class="badge bg-warning text-dark">RESET_PENDING</span>
                                    @elseif ($status === 'SECURITY_LOCKED')
                                        <span class="badge bg-danger">SECURITY_LOCKED</span>
                                    @elseif ($status === 'BANNED')
                                        <span class="badge bg-dark border border-danger text-danger">BANNED</span>
                                    @endif
                                </td>
                                <td class="small">
                                    @if ($enr)
                                        <strong>{{ $enr->device_model ?: 'Unknown Device' }}</strong>
                                        @if ($enr->android_version)
                                            (Android {{ $enr->android_version }})
                                        @endif
                                        @if ($enr->is_virtual_env)
                                            <span class="badge bg-info text-dark">Virtual</span>
                                        @endif
                                        <br>
                                        <code>{{ $enr->enrollment_id }}</code>
                                        <span class="text-muted">({{ $enr->ip_address ?: '-' }})</span>
                                    @elseif ($license->hwid_hash)
                                        <code>{{ $license->hwid_hash }}</code>
                                    @else
                                        <span class="text-muted">Not bound</span>
                                    @endif
                                </td>
                                <td class="small text-nowrap">
                                    {{ $license->reset_count }} / {{ $license->effectiveMaxResets() }}
                                </td>
                                <td class="small text-nowrap">
                                    @if ($license->expires_at === null)
                                        <span class="text-success">Lifetime</span>
                                    @elseif ($license->isExpired())
                                        <span class="text-danger">Expired</span>
                                    @else
                                        {{ $license->expires_at->format('Y-m-d H:i') }}
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    <a class="btn btn-sm btn-outline-info"
                                        href="{{ route('license.show', ['application' => $application->id, 'license' => $license->id]) }}">
                                        Manage
                                    </a>
                                    @if ($status === 'SECURITY_LOCKED')
                                        <button class="btn btn-sm btn-warning"
                                            wire:click="unlockLicense({{ $license->id }})">Unlock</button>
                                    @elseif ($status === 'ACTIVE')
                                        <button class="btn btn-sm btn-outline-warning"
                                            wire:click="initiateReset({{ $license->id }})"
                                            onclick="return confirm('Revoke old device and issue one-time reset token?')">Reset</button>
                                    @endif

                                    @if ($license->is_banned && $status !== 'SECURITY_LOCKED')
                                        <button class="btn btn-sm btn-success"
                                            wire:click="unbanLicense({{ $license->id }})">Unban</button>
                                    @elseif ($status !== 'BANNED')
                                        <button class="btn btn-sm btn-outline-danger"
                                            wire:click="banLicense({{ $license->id }})">Ban</button>
                                    @endif

                                    <button class="btn btn-sm btn-danger"
                                        wire:click="deleteLicense({{ $license->id }})"
                                        onclick="return confirm('Delete this license permanently?')">Delete</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No licenses found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                {{ $licenses->links() }}
            </div>
        </div>
    </div>
</div>
