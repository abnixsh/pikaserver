<?php

namespace App\Livewire;

use App\Models\Application;
use App\Models\DeviceEnrollment;
use App\Models\License;
use App\Models\ResetRequest;
use App\Models\SecurityLog;
use Livewire\Component;

class DashboardPage extends Component
{
    public $application_count;
    public $license_count;
    public $active_device_count = 0;
    public $reset_pending_count = 0;
    public $security_locked_count = 0;
    public $pending_reset_requests = 0;
    public $recentLogs = [];

    public function mount()
    {
        $user = auth()->user();
        $isAdmin = $user->role === 'admin';

        $applicationIds = $isAdmin
            ? Application::pluck('id')
            : Application::where('user_id', $user->id)->pluck('id');

        $this->application_count = $applicationIds->count();
        $this->license_count = License::whereIn('application_id', $applicationIds)->count();
        $this->active_device_count = DeviceEnrollment::whereIn('application_id', $applicationIds)
            ->where('status', DeviceEnrollment::STATUS_ACTIVE)
            ->count();
        $this->reset_pending_count = License::whereIn('application_id', $applicationIds)
            ->where('status', License::STATUS_RESET_PENDING)
            ->count();
        $this->security_locked_count = License::whereIn('application_id', $applicationIds)
            ->where('status', License::STATUS_SECURITY_LOCKED)
            ->count();
        $this->pending_reset_requests = ResetRequest::whereIn('application_id', $applicationIds)
            ->where('status', ResetRequest::STATUS_PENDING)
            ->count();

        $this->recentLogs = SecurityLog::with('license', 'application')
            ->whereIn('application_id', $applicationIds)
            ->latest('id')
            ->limit(10)
            ->get();
    }

    public function render()
    {
        return view('livewire.dashboard-page');
    }
}
