<?php

namespace App\Livewire\Security;

use App\Models\Application;
use App\Models\LicenseTransfer;
use App\Models\ResetRequest;
use App\Services\LicenseResetService;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

class ResetRequestsPage extends Component
{
    use WithPagination;

    public string $statusFilter = 'PENDING';
    public ?string $issuedToken = null;
    public ?string $issuedTokenKey = null;

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function approve(int $requestId, LicenseResetService $resetService): void
    {
        $applicationIds = $this->accessibleApplicationIds();
        $req = ResetRequest::with('license')
            ->whereIn('application_id', $applicationIds)
            ->find($requestId);

        if (!$req) {
            session()->flash('error', 'Reset request not found.');
            return;
        }

        try {
            $res = $resetService->approveReset($req->id, [
                'user_id' => auth()->id(),
                'label' => 'Dashboard:' . auth()->user()->email,
            ]);
            $this->issuedToken = $res['plain_token'];
            $this->issuedTokenKey = $res['license']->license_key;
            session()->flash('success', "Reset #{$req->id} approved. One-time token issued and delivered to requester if via Telegram.");
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function reject(int $requestId, LicenseResetService $resetService): void
    {
        $applicationIds = $this->accessibleApplicationIds();
        $req = ResetRequest::whereIn('application_id', $applicationIds)->find($requestId);
        if (!$req) {
            return;
        }

        try {
            $resetService->rejectReset($req->id, [
                'user_id' => auth()->id(),
                'label' => 'Dashboard:' . auth()->user()->email,
            ], 'Rejected from Dashboard');
            session()->flash('success', "Reset #{$req->id} rejected.");
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render()
    {
        $applicationIds = $this->accessibleApplicationIds();

        $reqQuery = ResetRequest::with(['license.activeEnrollment', 'application'])
            ->whereIn('application_id', $applicationIds);

        if ($this->statusFilter !== 'ALL') {
            $reqQuery->where('status', $this->statusFilter);
        }

        $requests = $reqQuery->latest('id')->paginate(10, ['*'], 'requestsPage');

        $transfers = LicenseTransfer::with(['license', 'application'])
            ->whereIn('application_id', $applicationIds)
            ->latest('id')
            ->limit(20)
            ->get();

        return view('livewire.security.reset-requests-page', [
            'requests' => $requests,
            'transfers' => $transfers,
        ]);
    }

    private function accessibleApplicationIds()
    {
        $user = auth()->user();
        return $user->role === 'admin'
            ? Application::pluck('id')
            : Application::where('user_id', $user->id)->pluck('id');
    }
}
