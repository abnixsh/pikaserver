<?php

namespace App\Livewire\Auth;

use App\Mail\Auth\VerificationMail;
use Illuminate\Support\Facades\Mail;
use Livewire\Component;

class EmailVerificationPage extends Component
{
    public function resendVerification()
    {
        $user = auth()->user();
        if (!$user) {
            return redirect()->route('login');
        }

        if ($user->email_verified) {
            return redirect()->route('dashboard');
        }

        $token = bin2hex(random_bytes(20));
        $user->update(['verification_token' => $token]);

        $mail_data = [
            'subject' => 'Email Verification',
            'verification_url' => route('verify-email', ['token' => $token]),
        ];

        try {
            Mail::to($user->email)->send(new VerificationMail($mail_data));
            session()->flash('success', 'Verification link sent to your email.');
        } catch (\Throwable $th) {
            report($th);
            session()->flash('error', 'Failed to send verification email. Please verify SMTP settings in .env.');
        }
    }

    public function render()
    {
        return view('livewire.auth.email-verification-page')->layout('components.layouts.auth');
    }
}
