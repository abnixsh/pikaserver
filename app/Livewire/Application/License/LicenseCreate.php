<?php

namespace App\Livewire\Application\License;

use App\Models\License;
use Carbon\Carbon;
use Livewire\Component;

class LicenseCreate extends Component
{
    public $license_key, $expires_at, $max_resets;
    public $application;
    public $license_quantity = 1;

    protected $rules = [
        'license_key' => 'required|min:2|max:120',
        'expires_at' => 'nullable|date',
        'license_quantity' => 'required|integer|min:1|max:500',
        'max_resets' => 'nullable|integer|min:0|max:100',
    ];

    public function mount($application)
    {
        $this->application = $application;
        $this->license_quantity = 1;
    }

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName);
        if ((int) $this->license_quantity < 1) {
            $this->license_quantity = 1;
        }
        $this->license_key = strtoupper((string) $this->license_key);
        $this->license_key = preg_replace('/[^A-Za-z0-9-]/', '', $this->license_key);
    }

    public function createLicense()
    {
        try {
            $this->validate();

            $template = strtoupper(trim((string) $this->license_key));
            if (!str_contains($template, 'X')) {
                $template .= '-XXXX';
            }

            $expiresAt = $this->expires_at
                ? Carbon::parse($this->expires_at)->endOfDay()
                : null;
            $maxResets = ($this->max_resets !== null && $this->max_resets !== '')
                ? (int) $this->max_resets
                : null;

            for ($i = 0; $i < (int) $this->license_quantity; $i++) {
                $licenseMasked = preg_replace_callback('/X+/', function ($matches) {
                    return strtoupper(substr(bin2hex(random_bytes(strlen($matches[0]))), 0, strlen($matches[0])));
                }, $template);

                $created = License::create([
                    'license_key' => $licenseMasked,
                    'status' => License::STATUS_UNBOUND,
                    'is_used' => false,
                    'is_banned' => false,
                    'max_resets' => $maxResets,
                    'expires_at' => $expiresAt,
                    'application_id' => $this->application->id,
                ]);

                $this->application->increment('license_count', 1);

                if (!$created) {
                    session()->flash('error', 'License could not be created');
                    return;
                }
            }

            session()->flash('success', 'Licenses created successfully');
            $this->reset('license_key', 'expires_at', 'max_resets');
            $this->license_quantity = 1;
            $this->dispatch('license-created');
        } catch (\Throwable $th) {
            session()->flash('error', $th->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.application.license.license-create');
    }
}
