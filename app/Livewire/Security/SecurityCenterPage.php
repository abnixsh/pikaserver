<?php

namespace App\Livewire\Security;

use App\Models\Application;
use App\Models\License;
use App\Models\SecurityLog;
use App\Services\LicenseResetService;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

class SecurityCenterPage extends Component
{
    use WithPagination;

    public string $severityFilter = 'ALL';
    public string $search = '';
    public ?string $issuedToken = null;
    public ?string $issuedTokenKey = null;

    public function updatingSeverityFilter(): void
    {
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function unlock(int $licenseId, string $mode, LicenseResetService $resetService): void
    {
        $applicationIds = $this->accessibleApplicationIds();
        $license = License::whereIn('application_id', $applicationIds)->find($licenseId);
        if (!$license) {
            return;
        }

        try {
            $res = $resetService->unlockSecurityLockedLicense(
                $license->id,
                (int) auth()->id(),
                'Dashboard:' . auth()->user()->email,
                $mode,
                'Unlocked from Security Center'
            );
            $this->issuedToken = $res['plain_token'];
            $this->issuedTokenKey = $license->license_key;
            session()->flash('success', "License {$license->license_key} unlocked (status: {$res['license']->status}).");
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function ban(int $licenseId, LicenseResetService $resetService): void
    {
        $applicationIds = $this->accessibleApplicationIds();
        $license = License::whereIn('application_id', $applicationIds)->find($licenseId);
        if (!$license) {
            return;
        }

        $resetService->permanentlyBanLicense(
            $license->id,
            'Dashboard:' . auth()->user()->email,
            'Permanently banned after security lock review'
        );
        session()->flash('success', "License {$license->license_key} permanently banned.");
    }

    public function render()
    {
        $applicationIds = $this->accessibleApplicationIds();

        $lockedLicenses = License::with('application')
            ->whereIn('application_id', $applicationIds)
            ->where('status', License::STATUS_SECURITY_LOCKED)
            ->latest('security_locked_at')
            ->get();

        $logsQuery = SecurityLog::with(['license', 'application'])
            ->whereIn('application_id', $applicationIds);

        if ($this->severityFilter !== 'ALL') {
            $logsQuery->where('severity', $this->severityFilter);
        }

        if ($this->search !== '') {
            $term = '%' . trim($this->search) . '%';
            $logsQuery->where(function ($q) use ($term) {
                $q->where('event_type', 'like', $term)
                    ->orWhere('message', 'like', $term)
                    ->orWhere('installation_uuid', 'like', $term)
                    ->orWhere('ip_address', 'like', $term)
                    ->orWhere('device_model', 'like', $term);
            });
        }

        $logs = $logsQuery->latest('id')->paginate(15);

        return view('livewire.security.security-center-page', [
            'lockedLicenses' => $lockedLicenses,
            'logs' => $logs,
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
