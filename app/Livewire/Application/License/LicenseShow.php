<?php

namespace App\Livewire\Application\License;

use App\Models\Application;
use App\Models\DeviceEnrollment;
use App\Models\License;
use App\Models\SecurityLog;
use App\Services\LicenseResetService;
use App\Services\SecurityLoggerService;
use Livewire\Component;
use RuntimeException;

class LicenseShow extends Component
{
    public Application $application;
    public License $license;

    public $max_resets;
    public string $resetReason = '';
    public string $targetUuid = '';
    public bool $bypassLimit = false;
    public string $unlockNote = '';
    public string $banReason = '';
    public ?string $issuedToken = null;

    public function mount($application, $license)
    {
        $this->application = Application::findOrFail($application);
        if (auth()->id() !== $this->application->user_id && auth()->user()->role !== 'admin') {
            return redirect()->route('applications');
        }

        $this->license = License::where('application_id', $this->application->id)
            ->findOrFail($license);

        $this->max_resets = $this->license->max_resets;
    }

    public function updateMaxResets(): void
    {
        $this->validate([
            'max_resets' => 'nullable|integer|min:0|max:100',
        ]);

        $value = ($this->max_resets === '' || $this->max_resets === null) ? null : (int) $this->max_resets;
        $this->license->update(['max_resets' => $value]);
        $this->license->refresh();
        session()->flash('success', 'Reset limit updated.');
    }

    public function issueReset(LicenseResetService $resetService): void
    {
        try {
            $res = $resetService->initiateAdminReset(
                $this->license->id,
                (int) auth()->id(),
                'Dashboard:' . auth()->user()->email,
                $this->resetReason ?: 'Admin reset via License Details',
                $this->targetUuid ?: null,
                $this->bypassLimit
            );

            $this->issuedToken = $res['plain_token'];
            $this->license = $res['license'];
            $this->reset('resetReason', 'targetUuid', 'bypassLimit');
            session()->flash('success', 'Device reset approved. Old enrollment revoked; one-time token generated.');
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function unlock(string $mode, LicenseResetService $resetService): void
    {
        try {
            $res = $resetService->unlockSecurityLockedLicense(
                $this->license->id,
                (int) auth()->id(),
                'Dashboard:' . auth()->user()->email,
                $mode,
                $this->unlockNote ?: 'Unlocked after admin investigation',
                $this->targetUuid ?: null
            );

            $this->issuedToken = $res['plain_token'];
            $this->license = $res['license'];
            $this->reset('unlockNote', 'targetUuid');
            session()->flash('success', "SECURITY_LOCKED license unlocked (new status: {$this->license->status}).");
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function banLicense(LicenseResetService $resetService): void
    {
        $this->license = $resetService->permanentlyBanLicense(
            $this->license->id,
            'Dashboard:' . auth()->user()->email,
            $this->banReason ?: 'Banned by Admin'
        );
        $this->reset('banReason');
        session()->flash('success', 'License permanently banned.');
    }

    public function unbanLicense(LicenseResetService $resetService): void
    {
        $this->license = $resetService->unbanLicense(
            $this->license->id,
            'Dashboard:' . auth()->user()->email
        );
        session()->flash('success', 'License unbanned.');
    }

    public function revokeEnrollment(int $enrollmentId, SecurityLoggerService $logger): void
    {
        $enrollment = DeviceEnrollment::where('license_id', $this->license->id)
            ->where('id', $enrollmentId)
            ->first();

        if (!$enrollment || $enrollment->status === DeviceEnrollment::STATUS_REVOKED) {
            return;
        }

        $enrollment->update([
            'status' => DeviceEnrollment::STATUS_REVOKED,
            'revoked_at' => now(),
            'revoke_reason' => 'MANUAL_ADMIN_REVOKE',
        ]);

        if ((int) $this->license->active_enrollment_id === (int) $enrollment->id) {
            $this->license->update([
                'status' => License::STATUS_UNBOUND,
                'is_used' => false,
                'active_enrollment_id' => null,
                'hwid_hash' => null,
            ]);
        }

        $logger->log(
            'DEVICE_REVOKED',
            sprintf('Enrollment %s manually revoked by %s.', $enrollment->enrollment_id, auth()->user()->email),
            [
                'application_id' => $this->application->id,
                'license_id' => $this->license->id,
                'enrollment_id' => $enrollment->id,
                'actor' => auth()->user()->email,
            ],
            SecurityLog::SEVERITY_WARNING
        );

        $this->license->refresh();
        session()->flash('success', 'Device enrollment revoked.');
    }

    public function render()
    {
        $this->license->load([
            'activeEnrollment',
            'deviceEnrollments',
            'transfers.resetRequest',
            'resetRequests',
            'securityLogs',
        ]);

        return view('livewire.application.license.license-show');
    }
}
