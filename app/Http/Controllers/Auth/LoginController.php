<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Simple session login using Laravel's built-in users table.
 * No registration page: users are created by the administrator.
 */
class LoginController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => 'required|string|max:150',
            'password' => 'required',
        ]);

        // 5 wrong passwords for one email from one address = wait a minute
        $key = 'login:' . strtolower($credentials['email']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'Too many attempts. Please try again in ' . RateLimiter::availableIn($key) . ' seconds.']);
        }

        // Employee code instead of an email address
        if (!str_contains($credentials['email'], '@')) {
            $credentials['email'] = User::whereNotNull('employee_code')->where('employee_code', trim($credentials['email']))->value('email') ?? '-';
        }

        if (Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            RateLimiter::clear($key);
            $request->session()->regenerate();
            flash_toast('success', 'Welcome, ' . Auth::user()->name);
            return redirect()->intended(route('dashboard'));
        }

        RateLimiter::hit($key, 60);
        return back()->withInput($request->only('email'))
            ->withErrors(['email' => 'The name or password is wrong. Please try again.']);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
