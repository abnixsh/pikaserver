<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;

class VerifyEmail extends Controller
{
    public function verify($token)
    {
        $user = $token ? User::where('verification_token', $token)->first() : null;

        if ($user) {
            $user->email_verified = true;
            $user->save();

            if (auth()->check()) {
                return redirect()->route('dashboard')->with('success', 'Email verified successfully.');
            }

            return redirect()->route('login')->with('success', 'Email verified successfully. You can now log in.');
        }

        if (auth()->check()) {
            session()->flash('error', 'Invalid verification token.');
            return redirect()->route('email-verification');
        }

        return redirect()->route('login')->with('error', 'Invalid verification token.');
    }
}
