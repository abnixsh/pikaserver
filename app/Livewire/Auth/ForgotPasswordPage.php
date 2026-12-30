<?php

namespace App\Livewire\Auth;

use App\Mail\Auth\ForgotPasswordMail;
use App\Models\ResetPassword;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Component;

class ForgotPasswordPage extends Component
{
    public $email;

    protected $rules = [
        'email' => 'required|email',
    ];

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName);
    }

    public function forgotPassword()
    {
        $this->validate();

        $isEmailExists = User::where('email', $this->email)->exists();
        if (!$isEmailExists) {
            session()->flash('error', 'Email not found!');
            return redirect()->route('forgot-password');
        }

        $verification_token = bin2hex(random_bytes(20));
        $ResetPassword = ResetPassword::create([
            'email' => $this->email,
            'token' => $verification_token,
            'expires_at' => now()->addHours(2),
        ]);

        if (!$ResetPassword) {
            session()->flash('error', 'Something went wrong!');
            return redirect()->route('forgot-password');
        }

        $mail_data = [
            'subject' => 'Reset Password',
            'reset_password_url' => route('reset-password', ['token' => $verification_token]),
        ];

        try {
            Mail::to($this->email)->send(new ForgotPasswordMail($mail_data));
            session()->flash('success', 'Password reset link sent on your email.');
        } catch (\Throwable $th) {
            report($th);
            session()->flash('error', 'Unable to send email. Please check SMTP configuration.');
        }
    }
    public function render()
    {
        return view('livewire.auth.forgot-password-page')->layout('components.layouts.auth');
    }
}
