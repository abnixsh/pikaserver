<div>
    @include('components.helper.alert')

    @if ($issuedToken)
        <div class="alert alert-warning border-0">
            <strong>Approved! One-Time Reset Token for <code>{{ $issuedTokenKey }}</code>:</strong>
            <code class="fs-5 ms-2">{{ $issuedToken }}</code>
        </div>
    @endif

    <div class="card rounded-4 mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="mb-0">Device Reset Requests (Telegram &amp; Admin Queue)</h6>
            <select class="form-select form-select-sm" style="width: 180px;" wire:model.live="statusFilter">
                <option value="PENDING">Pending Approval</option>
                <option value="APPROVED">Approved (Awaiting Device)</option>
                <option value="CONSUMED">Consumed</option>
                <option value="REJECTED">Rejected</option>
                <option value="LOCKED">Security Locked</option>
                <option value="ALL">All Requests</option>
            </select>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Status</th>
                            <th>App / License</th>
                            <th>Requester</th>
                            <th>Resets</th>
                            <th>Current / Old Device</th>
                            <th>Reason</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($requests as $req)
                            <tr>
                                <td>#{{ $req->id }}</td>
                                <td><span class="badge bg-info text-dark">{{ $req->status }}</span></td>
                                <td class="small">
                                    {{ $req->application?->name ?? '-' }}<br>
                                    @if ($req->license)
                                        <a href="{{ route('license.show', ['application' => $req->application_id, 'license' => $req->license_id]) }}">
                                            <code>{{ $req->license->license_key }}</code>
                                        </a>
                                    @endif
                                </td>
                                <td class="small">
                                    {{ $req->source }}<br>
                                    @if ($req->requester_telegram_username)
                                        <code>{{ '@' . ltrim($req->requester_telegram_username, '@') }}</code>
                                    @elseif ($req->requester_telegram_id)
                                        <code>ID: {{ $req->requester_telegram_id }}</code>
                                    @endif
                                </td>
                                <td class="small text-nowrap">
                                    {{ $req->license?->reset_count ?? 0 }} / {{ $req->license?->effectiveMaxResets() ?? '-' }}
                                </td>
                                <td class="small">
                                    @if ($req->old_device_snapshot)
                                        {{ $req->old_device_snapshot['device_model'] ?? 'Unknown' }}<br>
                                        <code>{{ $req->old_device_snapshot['enrollment_id'] ?? ($req->old_device_snapshot['legacy_hwid'] ?? '-') }}</code>
                                    @else
                                        <span class="text-muted">Unbound</span>
                                    @endif
                                </td>
                                <td class="small">{{ $req->reason ?: '-' }}</td>
                                <td class="text-nowrap">
                                    @if ($req->status === 'PENDING')
                                        <button class="btn btn-sm btn-success" wire:click="approve({{ $req->id }})">Approve</button>
                                        <button class="btn btn-sm btn-outline-danger" wire:click="reject({{ $req->id }})">Reject</button>
                                    @else
                                        <span class="small text-muted">{{ $req->reviewed_by_label ?: '-' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">No reset requests found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="mt-3">{{ $requests->links() }}</div>
            </div>
        </div>
    </div>

    <div class="card rounded-4">
        <div class="card-header"><h6 class="mb-0">Recent License Transfer History</h6></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle mb-0">
                    <thead>
                        <tr>
                            <th>License</th>
                            <th>Reset #</th>
                            <th>Status</th>
                            <th>From Device</th>
                            <th>To Device</th>
                            <th>Approved By</th>
                            <th>Dates</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($transfers as $tr)
                            <tr>
                                <td class="small">
                                    {{ $tr->application?->name ?? '-' }}<br>
                                    <code>{{ $tr->license?->license_key ?? '-' }}</code>
                                </td>
                                <td>#{{ $tr->reset_number }}</td>
                                <td><span class="badge bg-secondary">{{ $tr->status }}</span></td>
                                <td class="small">
                                    {{ $tr->from_device_snapshot['device_model'] ?? 'None' }}<br>
                                    <code>{{ $tr->from_device_snapshot['enrollment_id'] ?? '-' }}</code>
                                </td>
                                <td class="small">
                                    {{ $tr->to_device_snapshot['device_model'] ?? 'Pending' }}<br>
                                    <code>{{ $tr->to_device_snapshot['enrollment_id'] ?? '-' }}</code>
                                </td>
                                <td class="small">{{ $tr->approved_by ?: '-' }}</td>
                                <td class="small text-nowrap">
                                    Approved: {{ $tr->approved_at?->format('Y-m-d H:i') }}<br>
                                    Completed: {{ $tr->completed_at ? $tr->completed_at->format('Y-m-d H:i') : '-' }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-3">No device transfers recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
