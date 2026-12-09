<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAdminEmailRequest;
use App\Http\Requests\UpdatePasswordWithOtpRequest;
use App\Models\EmailSecuritySetting;
use App\Models\PasswordChangeOtp;
use App\Services\AuditService;
use App\Services\EmailOtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class PasswordSettingsController extends Controller
{
    public function show(Request $request, EmailOtpService $otpService): Response
    {
        $user = $request->user();
        $setting = EmailSecuritySetting::current();

        $activeOtp = PasswordChangeOtp::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        $sessionDriver = (string) config('session.driver', 'file');
        $otherSessionsCount = null;
        if ($sessionDriver === 'database' && $request->hasSession()) {
            $table = (string) config('session.table', 'sessions');
            if (Schema::hasTable($table)) {
                $otherSessionsCount = (int) DB::table($table)
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $request->session()->getId())
                    ->count();
            }
        }

        return Inertia::render('Settings/PasswordSettings', [
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_super_admin' => $user->isSuperAdmin(),
                'is_admin' => $user->isAdmin(),
                'password_changed_at' => $user->password_changed_at?->toIso8601String(),
            ],
            'securityStatus' => [
                'system_enabled' => (bool) $setting->allow_password_change,
                'user_permitted' => (bool) $user->password_change_enabled,
                'can_change_password' => $user->canChangeOwnPassword($setting),
                'smtp_configured' => $setting->hasCompleteSmtpCredentials(),
                'otp_expiry_minutes' => (int) ($setting->otp_expiry_minutes ?: 10),
                'otp_max_attempts' => (int) ($setting->otp_max_attempts ?: 5),
                'cooldown_seconds' => $otpService->remainingCooldownSeconds($user),
                'active_otp_expires_at' => $activeOtp?->expires_at?->toIso8601String(),
                'session_driver' => $sessionDriver,
                'other_sessions_count' => $otherSessionsCount,
                'current_ip' => $request->ip(),
            ],
        ]);
    }

    public function sendOtp(Request $request, EmailOtpService $otpService): RedirectResponse
    {
        $user = $request->user();
        $setting = EmailSecuritySetting::current();

        if (!$setting->allow_password_change || !$user->password_change_enabled) {
            return redirect()->route('password.settings')
                ->with('error', 'Password change permission is not activated for your account. Please contact the Hospital Administrator.');
        }

        if (!$setting->hasCompleteSmtpCredentials()) {
            return redirect()->route('password.settings')
                ->with('error', 'Hospital SMTP email credentials are not configured yet. Please contact the Administrator.');
        }

        $cooldown = $otpService->remainingCooldownSeconds($user);
        if ($cooldown > 0) {
            return redirect()->route('password.settings')
                ->with('error', "Please wait {$cooldown} second(s) before requesting another Email OTP.");
        }

        try {
            $otpService->issueAndSendOtp($user, $setting, $request->ip(), $request->userAgent());

            AuditService::log(
                'user.password_otp_requested',
                'User',
                $user->id,
                "Password change Email OTP sent to {$user->email}"
            );

            return redirect()->route('password.settings')
                ->with('status', "A 6-digit verification OTP has been sent to {$user->email}.");
        } catch (\Throwable $e) {
            AuditService::log(
                'user.password_otp_failed',
                'User',
                $user->id,
                "Password change OTP delivery failed for {$user->email}: {$e->getMessage()}"
            );

            return redirect()->route('password.settings')
                ->with('error', $e->getMessage());
        }
    }

    public function updatePassword(UpdatePasswordWithOtpRequest $request, EmailOtpService $otpService): RedirectResponse
    {
        $user = $request->user();
        $setting = EmailSecuritySetting::current();

        if (!$user->canChangeOwnPassword($setting)) {
            return redirect()->route('password.settings')
                ->with('error', 'Password change permission is not activated for your account. Please contact the Hospital Administrator.');
        }

        $validated = $request->validated();

        if (!Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors([
                'current_password' => 'The current password you entered is incorrect.',
            ]);
        }

        $otpCheck = $otpService->verifyAndConsumeOtp($user, $validated['otp'], $setting);
        if (!$otpCheck['valid']) {
            return back()->withErrors([
                'otp' => $otpCheck['message'],
            ]);
        }

        $user->password = Hash::make($validated['new_password']);
        $user->password_changed_at = now();
        $user->save();

        if (!empty($validated['logout_other_sessions'])) {
            $otpService->logoutOtherSessions($user, $request);
        }

        AuditService::log(
            'user.password_changed',
            'User',
            $user->id,
            "User {$user->name} changed their password via Email OTP verification" . (!empty($validated['logout_other_sessions']) ? ' and signed out all other sessions.' : '.')
        );

        return redirect()->route('password.settings')
            ->with('status', 'Your password has been updated successfully.');
    }

    public function logoutOtherSessions(Request $request, EmailOtpService $otpService): RedirectResponse
    {
        $user = $request->user();
        $otpService->logoutOtherSessions($user, $request);

        AuditService::log(
            'user.other_sessions_logged_out',
            'User',
            $user->id,
            "User {$user->name} logged out all other active sessions."
        );

        return redirect()->route('password.settings')
            ->with('status', 'All other browser and device sessions have been signed out.');
    }

    public function updateAdminEmail(UpdateAdminEmailRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        if (!Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors([
                'email_current_password' => 'The current password you entered is incorrect.',
            ]);
        }

        $oldEmail = $user->email;
        $newEmail = $validated['email'];

        if (mb_strtolower($oldEmail, 'UTF-8') === mb_strtolower($newEmail, 'UTF-8')) {
            return redirect()->route('password.settings')
                ->with('status', 'Your email address is already set to this value.');
        }

        $user->email = $newEmail;
        $user->save();

        // Invalidate pending OTPs issued for the previous email address
        PasswordChangeOtp::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        AuditService::log(
            'user.admin_email_updated',
            'User',
            $user->id,
            "Administrator {$user->name} changed account email from {$oldEmail} to {$newEmail}."
        );

        return redirect()->route('password.settings')
            ->with('status', "Administrator email address updated to {$user->email}.");
    }
}
