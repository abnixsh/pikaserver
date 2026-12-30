<?php

namespace App\Livewire\Auth;

use Livewire\Component;

class LoginPage extends Component
{
    public $email, $password, $remember_me;

    protected $rules = [
        'email' => 'required|email',
        'password' => 'required|min:8',
    ];

    public function mount()
    {
        //
    }

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName);
    }

    public function login()
    {
        $this->validate();

        if (auth()->attempt(['email' => $this->email, 'password' => $this->password], (bool) $this->remember_me)) {
            session()->regenerate();
            return redirect()->route('dashboard');
        }

        session()->flash('error', 'Email or password is incorrect.');
        return redirect()->route('login');
    }

    public function render()
    {
        return view('livewire.auth.login-page')->layout('components.layouts.auth');
    }
}
