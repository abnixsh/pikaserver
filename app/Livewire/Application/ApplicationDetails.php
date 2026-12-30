<?php

namespace App\Livewire\Application;

use Livewire\Component;

class ApplicationDetails extends Component
{
    public $name, $secret, $owner_id;
    public $application;
    public $is_active = true;
    public $default_max_resets = 3;
    public $reset_token_ttl_hours = 24;
    public $offline_grace_hours = 24;
    public $lock_on_device_mismatch = false;

    public function mount($application)
    {
        $this->application = $application;
        $this->name = $application->name;
        $this->secret = $application->secret;
        $this->owner_id = $application->user->owner_id;
        $this->is_active = (bool) $application->is_active;
        $this->default_max_resets = (int) ($application->default_max_resets ?? 3);
        $this->reset_token_ttl_hours = (int) ($application->reset_token_ttl_hours ?? 24);
        $this->offline_grace_hours = (int) ($application->offline_grace_hours ?? 24);
        $this->lock_on_device_mismatch = (bool) ($application->lock_on_device_mismatch ?? false);
    }

    public function saveSettings()
    {
        $this->validate([
            'default_max_resets' => 'required|integer|min:0|max:100',
            'reset_token_ttl_hours' => 'required|integer|min:1|max:720',
            'offline_grace_hours' => 'required|integer|min:1|max:720',
        ]);

        $this->application->update([
            'is_active' => (bool) $this->is_active,
            'default_max_resets' => (int) $this->default_max_resets,
            'reset_token_ttl_hours' => (int) $this->reset_token_ttl_hours,
            'offline_grace_hours' => (int) $this->offline_grace_hours,
            'lock_on_device_mismatch' => (bool) $this->lock_on_device_mismatch,
        ]);

        session()->flash('success', 'Application security settings updated.');
    }

    public function regenerateSecret()
    {
        $newSecret = bin2hex(random_bytes(20));
        $this->application->update(['secret' => $newSecret]);
        $this->secret = $newSecret;
        session()->flash('success', 'Application API secret rotated.');
    }

    public function render()
    {
        return view('livewire.application.application-details');
    }
}
