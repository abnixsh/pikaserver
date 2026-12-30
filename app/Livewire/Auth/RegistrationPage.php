<?php

namespace App\Livewire\Auth;

use App\Mail\Auth\VerificationMail;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Component;

class RegistrationPage extends Component
{
    public $name, $email, $password, $password_confirmation;

    protected $rules = [
        'name' => 'required|min:3|max:50',
        'email' => 'required|email|unique:users',
        'password' => 'required|min:8|confirmed',
    ];

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName);
    }
    public function registration()
    {
        $this->validate();

        $verification_token = bin2hex(random_bytes(20));
        $owner_id = \Illuminate\Support\Str::random(10);
        $requireVerification = (bool) config('services.stark.require_email_verification', true);
        $isFirstUser = User::count() === 0;

        $user = User::create([
            'name' => $this->name,
            'email' => $this->email,
            'password' => Hash::make($this->password),
            'verification_token' => $verification_token,
            'email_verified' => !$requireVerification,
            'role' => $isFirstUser ? 'admin' : 'user',
            'owner_id' => $owner_id,
        ]);

        if ($requireVerification) {
            $mail_data = [
                'subject' => 'Email Verification',
                'verification_url' => route('verify-email', ['token' => $verification_token]),
            ];

            try {
                Mail::to($this->email)->send(new VerificationMail($mail_data));
                session()->flash('success', 'Account created! Check your email for the verification link.');
            } catch (\Throwable $th) {
                report($th);
                session()->flash('error', 'Account created, but verification email failed to send. Check SMTP settings or set AUTH_REQUIRE_EMAIL_VERIFICATION=false.');
            }
        } else {
            session()->flash('success', 'Account created successfully! You can now log in.');
        }

        return redirect()->route('login');
    }

    public function render()
    {
        return view('livewire.auth.registration-page')->layout('components.layouts.auth');
    }
}
