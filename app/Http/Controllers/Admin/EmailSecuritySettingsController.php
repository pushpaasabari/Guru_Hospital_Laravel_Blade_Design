<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TestEmailSettingsRequest;
use App\Http\Requests\UpdateEmailSecuritySettingsRequest;
use App\Models\EmailSecuritySetting;
use App\Models\User;
use App\Services\AuditService;
use App\Services\EmailOtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailSecuritySettingsController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeAdmin($request);

        $setting = EmailSecuritySetting::current();
        $staffUsers = User::query()
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'email',
                'role',
                'department',
                'is_active',
                'password_change_enabled',
                'password_changed_at',
            ]);

        return Inertia::render('Admin/EmailSecurity', [
            'settings' => $setting->toSafeArray(),
            'staffUsers' => $staffUsers->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role,
                'department' => $u->department,
                'is_active' => (bool) $u->is_active,
                'password_change_enabled' => (bool) $u->password_change_enabled,
                'password_changed_at' => $u->password_changed_at?->toIso8601String(),
            ])->values(),
            'stats' => [
                'total_users' => $staffUsers->count(),
                'permitted_users' => $staffUsers->where('password_change_enabled', true)->count(),
                'smtp_ready' => $setting->hasCompleteSmtpCredentials(),
            ],
        ]);
    }

    public function update(UpdateEmailSecuritySettingsRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $setting = EmailSecuritySetting::current();
        $setting->mailer = $validated['mailer'];
        $setting->smtp_host = $validated['smtp_host'] ?: null;
        $setting->smtp_port = (int) $validated['smtp_port'];
        $setting->smtp_encryption = $validated['smtp_encryption'];
        $setting->smtp_username = $validated['smtp_username'] ?: null;
        $setting->from_address = $validated['from_address'] ?: null;
        $setting->from_name = $validated['from_name'];
        $setting->reply_to_address = $validated['reply_to_address'] ?: null;
        $setting->allow_password_change = (bool) $validated['allow_password_change'];
        $setting->otp_expiry_minutes = (int) $validated['otp_expiry_minutes'];
        $setting->otp_max_attempts = (int) $validated['otp_max_attempts'];

        if (!empty($validated['clear_smtp_password'])) {
            $setting->setSmtpPassword(null);
        } elseif (!empty($validated['smtp_password'])) {
            $setting->setSmtpPassword($validated['smtp_password']);
        }

        $setting->updated_by = $user->id;
        $setting->save();

        AuditService::log(
            'security.email_settings_updated',
            'EmailSecuritySetting',
            $setting->id,
            sprintf(
                'Email OTP & password change settings updated by %s (host: %s, port: %d, allow_password_change: %s)',
                $user->name,
                $setting->smtp_host ?: 'not set',
                $setting->smtp_port,
                $setting->allow_password_change ? 'active' : 'disabled'
            )
        );

        return redirect()->route('admin.email-security.index')
            ->with('status', 'Email credentials and password change settings saved securely.');
    }

    public function testEmail(TestEmailSettingsRequest $request, EmailOtpService $otpService): RedirectResponse
    {
        $user = $request->user();
        $recipient = $request->validated('test_recipient_email');
        $setting = EmailSecuritySetting::current();

        if (!$setting->hasCompleteSmtpCredentials()) {
            return redirect()->route('admin.email-security.index')
                ->with('error', 'Please enter and save SMTP Host and From Email Address before sending a test email.');
        }

        try {
            $otpService->sendTestEmail($setting, $recipient, $user->name);

            $setting->last_test_status = 'success';
            $setting->last_test_message = "Test OTP email delivered to {$recipient}.";
            $setting->last_tested_at = now();
            $setting->updated_by = $user->id;
            $setting->save();

            AuditService::log(
                'security.email_test_sent',
                'EmailSecuritySetting',
                $setting->id,
                "Test OTP email sent to {$recipient} by {$user->name}"
            );

            return redirect()->route('admin.email-security.index')
                ->with('status', "Test email sent successfully to {$recipient}.");
        } catch (\Throwable $e) {
            $setting->last_test_status = 'failed';
            $setting->last_test_message = $e->getMessage();
            $setting->last_tested_at = now();
            $setting->updated_by = $user->id;
            $setting->save();

            AuditService::log(
                'security.email_test_failed',
                'EmailSecuritySetting',
                $setting->id,
                "Test OTP email to {$recipient} failed: {$e->getMessage()}"
            );

            return redirect()->route('admin.email-security.index')
                ->with('error', 'SMTP test failed: ' . $e->getMessage());
        }
    }

    public function activateAllStaff(Request $request): RedirectResponse
    {
        $user = $this->authorizeAdmin($request);

        $affected = User::query()
            ->where('is_active', true)
            ->where('password_change_enabled', false)
            ->update(['password_change_enabled' => true]);

        AuditService::log(
            'security.password_permission_bulk_activated',
            'User',
            null,
            "Administrator {$user->name} activated password change permission for {$affected} active staff account(s)."
        );

        return redirect()->route('admin.email-security.index')
            ->with('status', "Activated password change permission for {$affected} active staff account(s).");
    }

    private function authorizeAdmin(Request $request): User
    {
        $user = $request->user();
        if (!$user || !$user->isSuperAdmin()) {
            abort(403, 'Only Super Admin can access SMTP Email Credentials & Security settings.');
        }

        return $user;
    }
}
