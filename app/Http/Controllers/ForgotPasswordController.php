<?php

namespace App\Http\Controllers;

use App\Models\EmailSecuritySetting;
use App\Models\PasswordChangeOtp;
use App\Models\User;
use App\Services\AuditService;
use App\Services\EmailOtpService;
use App\Support\SecurityInputSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ForgotPasswordController extends Controller
{
    public function sendOtp(Request $request, EmailOtpService $otpService): RedirectResponse
    {
        $sanitizedEmail = SecurityInputSanitizer::sanitizeEmail($request->input('email'));
        $request->merge(['email' => $sanitizedEmail]);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:150'],
        ], [
            'email.required' => 'Please enter your registered hospital email address.',
            'email.email' => 'Please enter a valid email address.',
        ]);

        $email = mb_strtolower($validated['email'], 'UTF-8');
        $setting = EmailSecuritySetting::current();

        if (!$setting->hasCompleteSmtpCredentials()) {
            return back()->withErrors([
                'forgot_email' => 'Hospital SMTP email credentials are not configured yet. Please contact the Super Admin.',
            ]);
        }

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if (!$user) {
            AuditService::log(
                'user.forgot_password_unknown_email',
                'User',
                null,
                "Forgot password OTP requested for unregistered email: {$email}"
            );

            return back()->withErrors([
                'forgot_email' => 'No active hospital account was found matching that email address.',
            ]);
        }

        if (!$user->is_active) {
            AuditService::log(
                'user.forgot_password_blocked_inactive',
                'User',
                $user->id,
                "Forgot password OTP blocked for deactivated account {$user->email}"
            );

            return back()->withErrors([
                'forgot_email' => 'Your account has been deactivated. Please contact the Hospital Administrator.',
            ]);
        }

        $cooldown = $otpService->remainingCooldownSeconds($user);
        if ($cooldown > 0) {
            return back()
                ->with('forgot_email', $user->email)
                ->with('forgot_otp_sent', true)
                ->with('forgot_cooldown', $cooldown)
                ->withErrors([
                    'forgot_email' => "Please wait {$cooldown} second(s) before requesting another Email OTP.",
                ]);
        }

        try {
            $otpService->issueAndSendOtp(
                $user,
                $setting,
                $request->ip(),
                $request->userAgent(),
                isForgotPassword: true
            );

            AuditService::log(
                'user.forgot_password_otp_sent',
                'User',
                $user->id,
                "Forgot password Email OTP sent to {$user->email}"
            );

            return back()
                ->with('forgot_email', $user->email)
                ->with('forgot_otp_sent', true)
                ->with('forgot_cooldown', EmailOtpService::RESEND_COOLDOWN_SECONDS)
                ->with('status', "A 6-digit password reset OTP has been sent to {$user->email}.");
        } catch (\Throwable $e) {
            AuditService::log(
                'user.forgot_password_otp_failed',
                'User',
                $user->id,
                "Forgot password OTP delivery failed for {$user->email}: {$e->getMessage()}"
            );

            return back()->withErrors([
                'forgot_email' => 'Unable to send the reset code right now. Please try again later or contact the Administrator.',
            ]);
        }
    }

    public function reset(Request $request, EmailOtpService $otpService): RedirectResponse
    {
        $request->merge([
            'email' => SecurityInputSanitizer::sanitizeEmail($request->input('email')),
            'otp' => SecurityInputSanitizer::sanitizeOtp($request->input('otp')),
            'new_password' => SecurityInputSanitizer::sanitizeSecret($request->input('new_password')) ?? '',
            'new_password_confirmation' => SecurityInputSanitizer::sanitizeSecret($request->input('new_password_confirmation')) ?? '',
        ]);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:150'],
            'otp' => ['required', 'digits:6'],
            'new_password' => ['required', 'string', 'min:8', 'max:128', 'confirmed'],
        ], [
            'otp.digits' => 'The Email OTP must be a valid 6-digit code.',
        ]);

        $email = mb_strtolower($validated['email'], 'UTF-8');
        $setting = EmailSecuritySetting::current();

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if (!$user) {
            return back()->withErrors([
                'forgot_email' => 'No hospital account was found matching that email address.',
            ]);
        }

        if (!$user->is_active) {
            return back()->withErrors([
                'forgot_email' => 'Your account has been deactivated. Please contact the Hospital Administrator.',
            ]);
        }

        $otpCheck = $otpService->verifyAndConsumeOtp($user, $validated['otp'], $setting);
        if (!$otpCheck['valid']) {
            return back()
                ->with('forgot_email', $user->email)
                ->with('forgot_otp_sent', true)
                ->withErrors([
                    'forgot_otp' => $otpCheck['message'],
                ]);
        }

        DB::transaction(function () use ($user, $validated) {
            $user->password = Hash::make($validated['new_password']);
            $user->password_changed_at = now();
            $user->rotateSessionVersion();

            PasswordChangeOtp::query()
                ->where('user_id', $user->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            AuditService::log(
                'user.password_reset_via_forgot_otp',
                'User',
                $user->id,
                "User {$user->name} ({$user->email}) reset password via Forgot Password Email OTP verification."
            );
        });

        return redirect()->route('login')
            ->with('status', 'Your password has been reset successfully. You can now sign in with your new password.');
    }
}
