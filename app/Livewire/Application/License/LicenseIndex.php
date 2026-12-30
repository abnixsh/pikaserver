<?php

namespace App\Livewire\Application\License;

use App\Models\License;
use App\Services\LicenseResetService;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

class LicenseIndex extends Component
{
    use WithPagination;

    public $application;
    public string $search = '';
    public string $statusFilter = 'ALL';
    public ?string $issuedToken = null;
    public ?string $issuedTokenKey = null;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function unbanLicense($id, LicenseResetService $resetService)
    {
        $license = License::where('application_id', $this->application->id)->find($id);
        if ($license) {
            $resetService->unbanLicense($license->id, 'Dashboard:' . auth()->user()->email);
            $this->dispatch('license-unbanned');
            session()->flash('success', 'License unbanned successfully');
        }
    }

    public function banLicense($id, LicenseResetService $resetService)
    {
        $license = License::where('application_id', $this->application->id)->find($id);
        if ($license) {
            $resetService->permanentlyBanLicense($license->id, 'Dashboard:' . auth()->user()->email, 'Banned by Admin');
            $this->dispatch('license-banned');
            session()->flash('success', 'License banned successfully');
        }
    }

    public function initiateReset($id, LicenseResetService $resetService)
    {
        $license = License::where('application_id', $this->application->id)->find($id);
        if (!$license) {
            return;
        }

        try {
            $res = $resetService->initiateAdminReset(
                $license->id,
                (int) auth()->id(),
                'Dashboard:' . auth()->user()->email,
                'Initiated from Application license table'
            );
            $this->issuedToken = $res['plain_token'];
            $this->issuedTokenKey = $license->license_key;
            session()->flash('success', "Reset approved for {$license->license_key}. One-time token issued.");
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function unlockLicense($id, LicenseResetService $resetService)
    {
        $license = License::where('application_id', $this->application->id)->find($id);
        if (!$license) {
            return;
        }

        try {
            $res = $resetService->unlockSecurityLockedLicense(
                $license->id,
                (int) auth()->id(),
                'Dashboard:' . auth()->user()->email,
                'RESET_PENDING',
                'Unlocked from Application license table'
            );
            $this->issuedToken = $res['plain_token'];
            $this->issuedTokenKey = $license->license_key;
            session()->flash('success', "SECURITY_LOCKED license {$license->license_key} unlocked with fresh one-time token.");
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function deleteLicense($id)
    {
        $license = License::where('application_id', $this->application->id)->find($id);
        if ($license) {
            $this->application->decrement('license_count', 1);
            $license->delete();
            $this->dispatch('license-deleted');
            session()->flash('success', 'License deleted successfully');
        }
    }

    #[On(['license-created', 'license-deleted', 'license-banned', 'license-unbanned'])]
    public function render()
    {
        $query = License::with('activeEnrollment', 'application')
            ->where('application_id', $this->application->id);

        if ($this->search !== '') {
            $term = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('license_key', 'like', $term)
                    ->orWhere('hwid_hash', 'like', $term);
            });
        }

        if ($this->statusFilter !== 'ALL') {
            $query->where('status', $this->statusFilter);
        }

        $licenses = $query->latest('id')->paginate(10);

        return view('livewire.application.license.license-index', [
            'licenses' => $licenses,
        ]);
    }
}
