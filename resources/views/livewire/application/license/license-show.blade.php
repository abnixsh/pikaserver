<div>
    @include('components.helper.alert')

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="mb-0">License: <code>{{ $license->license_key }}</code></h5>
            <small class="text-muted">Application: {{ $application->name }}</small>
        </div>
        <a href="{{ route('application.show', $application->id) }}" class="btn btn-sm btn-outline-secondary">
            <i class="fa-solid fa-arrow-left"></i> Back to {{ $application->name }}
        </a>
    </div>

    @if ($issuedToken)
        <div class="alert alert-warning border-0">
            <strong>One-Time Reset Token Generated:</strong>
            <code class="fs-5 ms-2">{{ $issuedToken }}</code>
            <div class="small mt-1">Valid only for one activation. If an unauthorized device attempts to use this license while <code>RESET_PENDING</code>, it will automatically become <code>SECURITY_LOCKED</code>.</div>
        </div>
    @endif

    @if ($license->effectiveStatus() === 'SECURITY_LOCKED')
        <div class="alert alert-danger border-0">
            <h6 class="fw-bold mb-1">SECURITY_LOCKED — Suspicious Device Activity Detected</h6>
            <div class="small mb-2"><strong>Lock Reason:</strong> {{ $license->security_lock_reason ?: 'Unauthorized device activity' }}</div>
            <pre class="mb-0 small text-white bg-dark bg-opacity-50 p-2 rounded">{{ \App\Models\License::SECURITY_LOCKED_MESSAGE }}</pre>
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-5">
            <div class="card rounded-4 h-100">
                <div class="card-header"><h6 class="mb-0">License Overview &amp; Reset Limit</h6></div>
                <div class="card-body">
                    <table class="table table-sm mb-3">
                        <tr>
                            <th>Status</th>
                            <td><span class="badge bg-info text-dark">{{ $license->effectiveStatus() }}</span></td>
                        </tr>
                        <tr>
                            <th>Resets Used</th>
                            <td>{{ $license->reset_count }} / {{ $license->effectiveMaxResets() }} (Remaining: {{ $license->remainingResets() }})</td>
                        </tr>
                        <tr>
                            <th>Expires At</th>
                            <td>{{ $license->expires_at ? $license->expires_at->format('Y-m-d H:i UTC') : 'Lifetime' }}</td>
                        </tr>
                        <tr>
                            <th>Last Login</th>
                            <td>{{ $license->last_login_at ? $license->last_login_at->format('Y-m-d H:i UTC') : 'Never' }}</td>
                        </tr>
                    </table>

                    <form class="row g-2 align-items-end" wire:submit.prevent="updateMaxResets">
                        <div class="col-8">
                            <label class="form-label small">Custom Max Resets (blank = app default)</label>
                            <input type="number" class="form-control form-control-sm" min="0" max="100"
                                placeholder="App default ({{ $application->default_max_resets ?? 3 }})" wire:model="max_resets">
                        </div>
                        <div class="col-4">
                            <button type="submit" class="btn btn-sm btn-primary w-100">Save Limit</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="card rounded-4 h-100">
                <div class="card-header"><h6 class="mb-0">Admin Device Reset &amp; Security Controls</h6></div>
                <div class="card-body">
                    @if ($license->effectiveStatus() === 'SECURITY_LOCKED')
                        <div class="mb-3">
                            <label class="form-label small">Investigation / Unlock Note</label>
                            <input type="text" class="form-control form-control-sm mb-2" placeholder="Verified customer identity..."
                                wire:model="unlockNote">
                            <label class="form-label small">Optional Target Installation UUID (restrict reset to exact UUID)</label>
                            <input type="text" class="form-control form-control-sm mb-2" placeholder="Optional installation UUID"
                                wire:model="targetUuid">
                            <div class="d-flex flex-wrap gap-2">
                                <button class="btn btn-sm btn-warning" wire:click="unlock('RESET_PENDING')">
                                    Unlock &amp; Issue Reset Token
                                </button>
                                <button class="btn btn-sm btn-outline-success" wire:click="unlock('UNBOUND')">
                                    Unlock to Unbound
                                </button>
                                <button class="btn btn-sm btn-danger" wire:click="banLicense">
                                    Confirm Permanent Ban
                                </button>
                            </div>
                        </div>
                    @else
                        <form class="row g-2 mb-3" wire:submit.prevent="issueReset">
                            <div class="col-md-6">
                                <label class="form-label small">Reset Reason</label>
                                <input type="text" class="form-control form-control-sm" placeholder="Customer changed phone"
                                    wire:model="resetReason">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Target Installation UUID (optional)</label>
                                <input type="text" class="form-control form-control-sm" placeholder="Leave blank to authorize via token"
                                    wire:model="targetUuid">
                            </div>
                            <div class="col-12 d-flex justify-content-between align-items-center">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="bypassLimit" wire:model="bypassLimit">
                                    <label class="form-check-label small" for="bypassLimit">Admin override reset limit</label>
                                </div>
                                <button type="submit" class="btn btn-sm btn-warning"
                                    @disabled($license->is_banned)>
                                    Revoke Old Device &amp; Issue Reset Token
                                </button>
                            </div>
                        </form>

                        <hr>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            @if ($license->is_banned)
                                <button class="btn btn-sm btn-success" wire:click="unbanLicense">Unban License</button>
                            @else
                                <input type="text" class="form-control form-control-sm" style="max-width: 280px;"
                                    placeholder="Ban reason (optional)" wire:model="banReason">
                                <button class="btn btn-sm btn-outline-danger" wire:click="banLicense">Permanently Ban</button>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card rounded-4 mb-4">
        <div class="card-header"><h6 class="mb-0">Device Enrollments (Cryptographic Bindings)</h6></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Enrollment ID</th>
                            <th>Status</th>
                            <th>Installation UUID &amp; Key</th>
                            <th>Diagnostics (Model / OS / Env)</th>
                            <th>Android ID (Supp.)</th>
                            <th>Timestamps</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($license->deviceEnrollments as $enr)
                            <tr>
                                <td><code>{{ $enr->enrollment_id }}</code></td>
                                <td>
                                    <span class="badge {{ $enr->status === 'ACTIVE' ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $enr->status }}
                                    </span>
                                </td>
                                <td class="small">
                                    UUID: <code>{{ $enr->installation_uuid }}</code><br>
                                    Algo: <code>{{ $enr->key_algorithm }}</code>
                                    @if ($enr->is_hardware_backed)
                                        <span class="badge bg-primary">Keystore HW</span>
                                    @endif
                                    <br>
                                    Key FP: <code>{{ substr($enr->public_key_fingerprint, 0, 16) }}...</code>
                                </td>
                                <td class="small">
                                    {{ $enr->device_model ?: '-' }} / Android {{ $enr->android_version ?: '?' }}<br>
                                    @if ($enr->is_virtual_env)
                                        <span class="badge bg-info text-dark">Virtual Env (e.g. VPhoneOS)</span>
                                    @endif
                                    <span class="text-muted">IP: {{ $enr->ip_address ?: '-' }}</span>
                                </td>
                                <td class="small"><code>{{ $enr->android_id ?: 'N/A' }}</code></td>
                                <td class="small text-nowrap">
                                    Enrolled: {{ $enr->enrolled_at?->format('Y-m-d H:i') }}<br>
                                    Verified: {{ $enr->last_verified_at?->format('Y-m-d H:i') }}
                                    @if ($enr->revoked_at)
                                        <br><span class="text-danger">Revoked: {{ $enr->revoked_at->format('Y-m-d H:i') }} ({{ $enr->revoke_reason }})</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($enr->status === 'ACTIVE')
                                        <button class="btn btn-sm btn-outline-danger"
                                            wire:click="revokeEnrollment({{ $enr->id }})"
                                            onclick="return confirm('Revoke this device binding?')">Revoke</button>
                                    @else
                                        <span class="text-muted small">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-3">No device enrollments recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card rounded-4 mb-4">
        <div class="card-header"><h6 class="mb-0">Transfer History</h6></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Reset #</th>
                            <th>Status</th>
                            <th>Old Device</th>
                            <th>New Device</th>
                            <th>Approved By</th>
                            <th>Timeline</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($license->transfers as $tr)
                            <tr>
                                <td>#{{ $tr->reset_number }}</td>
                                <td><span class="badge bg-secondary">{{ $tr->status }}</span></td>
                                <td class="small">
                                    @if ($tr->from_device_snapshot)
                                        {{ $tr->from_device_snapshot['device_model'] ?? 'Legacy/Unknown' }}<br>
                                        <code>{{ $tr->from_device_snapshot['enrollment_id'] ?? ($tr->from_device_snapshot['legacy_hwid'] ?? '-') }}</code>
                                    @else
                                        <span class="text-muted">None</span>
                                    @endif
                                </td>
                                <td class="small">
                                    @if ($tr->to_device_snapshot)
                                        {{ $tr->to_device_snapshot['device_model'] ?? 'Legacy/Unknown' }}<br>
                                        <code>{{ $tr->to_device_snapshot['enrollment_id'] ?? ($tr->to_device_snapshot['legacy_hwid'] ?? '-') }}</code>
                                    @else
                                        <span class="text-muted">Awaiting activation</span>
                                    @endif
                                </td>
                                <td class="small">{{ $tr->approved_by ?: '-' }}</td>
                                <td class="small text-nowrap">
                                    Approved: {{ $tr->approved_at?->format('Y-m-d H:i') }}<br>
                                    Completed: {{ $tr->completed_at ? $tr->completed_at->format('Y-m-d H:i') : '-' }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-3">No transfers recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card rounded-4">
        <div class="card-header"><h6 class="mb-0">Security Logs</h6></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Severity</th>
                            <th>Event</th>
                            <th>Actor / UUID</th>
                            <th>IP / Device</th>
                            <th>Message</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($license->securityLogs as $log)
                            <tr>
                                <td class="small text-nowrap">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td><span class="badge {{ $log->severity === 'CRITICAL' ? 'bg-danger' : ($log->severity === 'WARNING' ? 'bg-warning text-dark' : 'bg-info text-dark') }}">{{ $log->severity }}</span></td>
                                <td><code>{{ $log->event_type }}</code></td>
                                <td class="small">{{ $log->actor ?: '-' }}<br><code>{{ $log->installation_uuid ?: '-' }}</code></td>
                                <td class="small">{{ $log->ip_address ?: '-' }}<br>{{ $log->device_model ?: '-' }}</td>
                                <td class="small">{{ $log->message }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-3">No security logs for this license.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
