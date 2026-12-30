<div>
    @include('components.helper.alert')

    @if ($issuedToken)
        <div class="alert alert-warning border-0">
            <strong>Unlocked! One-Time Reset Token for <code>{{ $issuedTokenKey }}</code>:</strong>
            <code class="fs-5 ms-2">{{ $issuedToken }}</code>
        </div>
    @endif

    <div class="card rounded-4 mb-4 border-danger">
        <div class="card-header bg-danger bg-opacity-10">
            <h6 class="mb-0 text-danger"><i class="fa-solid fa-shield-halved"></i> SECURITY_LOCKED Licenses (Admin Investigation Queue)</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Application</th>
                            <th>License Key</th>
                            <th>Locked At</th>
                            <th>Lock Reason</th>
                            <th>Admin Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($lockedLicenses as $locked)
                            <tr>
                                <td>{{ $locked->application?->name ?? '-' }}</td>
                                <td>
                                    <a href="{{ route('license.show', ['application' => $locked->application_id, 'license' => $locked->id]) }}">
                                        <code>{{ $locked->license_key }}</code>
                                    </a>
                                </td>
                                <td class="small text-nowrap">{{ $locked->security_locked_at?->format('Y-m-d H:i:s') }}</td>
                                <td class="small">{{ $locked->security_lock_reason ?: '-' }}</td>
                                <td class="text-nowrap">
                                    <button class="btn btn-sm btn-warning" wire:click="unlock({{ $locked->id }}, 'RESET_PENDING')">
                                        Unlock + Reset Token
                                    </button>
                                    <button class="btn btn-sm btn-outline-success" wire:click="unlock({{ $locked->id }}, 'UNBOUND')">
                                        Unlock (Unbind)
                                    </button>
                                    <button class="btn btn-sm btn-danger" wire:click="ban({{ $locked->id }})"
                                        onclick="return confirm('Permanently ban this license?')">
                                        Permanent Ban
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-3">No SECURITY_LOCKED licenses.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card rounded-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="mb-0">Security Audit Logs</h6>
            <div class="d-flex flex-wrap gap-2">
                <input type="text" class="form-control form-control-sm" style="width: 240px;"
                    placeholder="Search event, UUID, IP, model..." wire:model.live.debounce.300ms="search">
                <select class="form-select form-select-sm" style="width: 150px;" wire:model.live="severityFilter">
                    <option value="ALL">All Severities</option>
                    <option value="CRITICAL">CRITICAL</option>
                    <option value="WARNING">WARNING</option>
                    <option value="INFO">INFO</option>
                </select>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Severity</th>
                            <th>Event</th>
                            <th>App / License</th>
                            <th>Device / UUID / IP</th>
                            <th>Message</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            <tr>
                                <td class="small text-nowrap">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td>
                                    <span class="badge {{ $log->severity === 'CRITICAL' ? 'bg-danger' : ($log->severity === 'WARNING' ? 'bg-warning text-dark' : 'bg-info text-dark') }}">
                                        {{ $log->severity }}
                                    </span>
                                </td>
                                <td><code>{{ $log->event_type }}</code></td>
                                <td class="small">
                                    {{ $log->application?->name ?? '-' }}<br>
                                    @if ($log->license)
                                        <a href="{{ route('license.show', ['application' => $log->application_id, 'license' => $log->license_id]) }}">
                                            <code>{{ $log->license->license_key }}</code>
                                        </a>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="small">
                                    {{ $log->device_model ?: '-' }}
                                    @if ($log->android_version)
                                        (Android {{ $log->android_version }})
                                    @endif
                                    <br>
                                    <code>{{ $log->installation_uuid ?: '-' }}</code><br>
                                    <span class="text-muted">IP: {{ $log->ip_address ?: '-' }}</span>
                                </td>
                                <td class="small">{{ $log->message }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No security logs found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="mt-3">{{ $logs->links() }}</div>
            </div>
        </div>
    </div>
</div>
