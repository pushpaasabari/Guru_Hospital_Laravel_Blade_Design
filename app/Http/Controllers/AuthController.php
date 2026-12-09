<?php

namespace App\Http\Controllers;

use App\Models\EmailSecuritySetting;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function showLoginForm(Request $request): Response
    {
        $setting = EmailSecuritySetting::current();

        return Inertia::render('Auth/Login', [
            'smtpReady' => $setting->hasCompleteSmtpCredentials(),
            'otpExpiryMinutes' => (int) ($setting->otp_expiry_minutes ?: 10),
            'openForgotPassword' => $request->routeIs('password.request'),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $user = Auth::user();

            if (!$user->is_active) {
                Auth::logout();
                throw ValidationException::withMessages([
                    'email' => 'Your account has been deactivated. Please contact the Hospital Administrator.',
                ]);
            }

            $request->session()->regenerate();
            $request->session()->put('auth_session_version', max(1, (int) ($user->session_version ?? 1)));

            AuditService::log('user.login', 'User', $user->id, "User {$user->name} logged in successfully.");

            return redirect()->intended(route('dashboard'));
        }

        AuditService::log('user.login_failed', 'User', null, "Failed login attempt for email: {$credentials['email']}");

        throw ValidationException::withMessages([
            'email' => __('auth.failed'),
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ($user) {
            AuditService::log('user.logout', 'User', $user->id, "User {$user->name} logged out.");
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

