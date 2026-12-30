<div>
    @include('components.helper.alert')

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card rounded-4 h-100">
                <div class="card-body text-center p-3">
                    <div class="mb-2 wh-48 bg-primary bg-opacity-10 text-primary rounded-circle d-inline-flex align-items-center justify-content-center">
                        <i class="fa-solid fa-boxes-stacked"></i>
                    </div>
                    <h3 class="mb-0">{{ $application_count }}</h3>
                    <p class="mb-0 small text-muted">Applications</p>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card rounded-4 h-100">
                <div class="card-body text-center p-3">
                    <div class="mb-2 wh-48 bg-success bg-opacity-10 text-success rounded-circle d-inline-flex align-items-center justify-content-center">
                        <i class="fa-solid fa-key"></i>
                    </div>
                    <h3 class="mb-0">{{ $license_count }}</h3>
                    <p class="mb-0 small text-muted">Total Licenses</p>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card rounded-4 h-100">
                <div class="card-body text-center p-3">
                    <div class="mb-2 wh-48 bg-info bg-opacity-10 text-info rounded-circle d-inline-flex align-items-center justify-content-center">
                        <i class="fa-solid fa-mobile-screen-button"></i>
                    </div>
                    <h3 class="mb-0">{{ $active_device_count }}</h3>
                    <p class="mb-0 small text-muted">Active Devices</p>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card rounded-4 h-100">
                <div class="card-body text-center p-3">
                    <div class="mb-2 wh-48 bg-warning bg-opacity-10 text-warning rounded-circle d-inline-flex align-items-center justify-content-center">
                        <i class="fa-solid fa-rotate"></i>
                    </div>
                    <h3 class="mb-0">{{ $reset_pending_count }}</h3>
                    <p class="mb-0 small text-muted">Reset Pending</p>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card rounded-4 h-100">
                <div class="card-body text-center p-3">
                    <div class="mb-2 wh-48 bg-secondary bg-opacity-10 text-light rounded-circle d-inline-flex align-items-center justify-content-center">
                        <i class="fa-solid fa-inbox"></i>
                    </div>
                    <h3 class="mb-0">{{ $pending_reset_requests }}</h3>
                    <p class="mb-0 small text-muted">Pending Approvals</p>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card rounded-4 h-100 border {{ $security_locked_count > 0 ? 'border-danger' : '' }}">
                <div class="card-body text-center p-3">
                    <div class="mb-2 wh-48 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center">
                        <i class="fa-solid fa-shield-halved"></i>
                    </div>
                    <h3 class="mb-0 {{ $security_locked_count > 0 ? 'text-danger' : '' }}">{{ $security_locked_count }}</h3>
                    <p class="mb-0 small text-muted">Security Locked</p>
                </div>
            </div>
        </div>
    </div>

    <div class="card rounded-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Recent Security &amp; Device Events</h6>
            <div class="d-flex gap-2">
                <a href="{{ route('resets') }}" class="btn btn-sm btn-outline-warning">Reset Requests</a>
                <a href="{{ route('security') }}" class="btn btn-sm btn-outline-danger">Security Center</a>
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
                            <th>Device / IP</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentLogs as $log)
                            <tr>
                                <td class="small text-nowrap">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td>
                                    @if ($log->severity === 'CRITICAL')
                                        <span class="badge bg-danger">CRITICAL</span>
                                    @elseif ($log->severity === 'WARNING')
                                        <span class="badge bg-warning text-dark">WARNING</span>
                                    @else
                                        <span class="badge bg-info text-dark">INFO</span>
                                    @endif
                                </td>
                                <td><code>{{ $log->event_type }}</code></td>
                                <td class="small">
                                    {{ $log->application?->name ?? '-' }}<br>
                                    <code>{{ $log->license?->license_key ?? '-' }}</code>
                                </td>
                                <td class="small">
                                    {{ $log->device_model ?: '-' }}
                                    @if ($log->android_version)
                                        (Android {{ $log->android_version }})
                                    @endif
                                    <br>
                                    <span class="text-muted">{{ $log->ip_address ?: '-' }}</span>
                                </td>
                                <td class="small">{{ $log->message }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No security events recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
