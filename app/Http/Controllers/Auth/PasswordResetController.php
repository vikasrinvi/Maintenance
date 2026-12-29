<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Forgot password: emails a link that is valid for 60 minutes. */
class PasswordResetController extends Controller
{
    public function request()
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        try {
            Password::sendResetLink(['email' => $request->email, 'is_active' => true]);
        } catch (\Throwable $e) {
            report($e);
            return back()->withInput()->withErrors(['email' => 'The email could not be sent. Please ask your administrator to reset the password.']);
        }
        // Same answer whether or not the account exists
        return back()->with('status', 'If this email belongs to an active account, a reset link has been sent to it.');
    }

    public function form(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->email]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate(['token' => 'required', 'email' => 'required|email', 'password' => 'required|string|min:8|confirmed']);

        $status = Password::reset($data + ['is_active' => true], function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $user->logHistory('password_reset', 'Password reset by email link');
        });

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'This reset link is not valid any more. Please ask for a new one.']);
        }
        flash_toast('success', 'Password changed. Please sign in.');
        return redirect()->route('login');
    }
}
