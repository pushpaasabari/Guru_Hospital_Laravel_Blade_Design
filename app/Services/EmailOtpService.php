<?php

namespace App\Services;

use App\Mail\PasswordChangeOtpMail;
use App\Models\EmailSecuritySetting;
use App\Models\PasswordChangeOtp;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Testing\Fakes\MailFake;
use RuntimeException;

class EmailOtpService
{
    public const RESEND_COOLDOWN_SECONDS = 60;

    /**
     * Configure Laravel's SMTP mailer dynamically from encrypted DB settings.
     */
    public function applyMailerConfiguration(EmailSecuritySetting $setting): void
    {
        if (!$setting->hasCompleteSmtpCredentials()) {
            throw new RuntimeException('SMTP email credentials are not configured. Contact the Hospital Administrator.');
        }

        $fromAddress = (string) $setting->from_address;
        $fromName = (string) ($setting->from_name ?: 'Guru Hospital');

        config([
            'mail.from.address' => $fromAddress,
            'mail.from.name' => $fromName,
        ]);

        // Keep Mail::fake() active in automated tests while still exercising configuration checks
        if (Mail::getFacadeRoot() instanceof MailFake) {
            return;
        }

        $encryption = strtolower(trim((string) $setting->smtp_encryption));
        $scheme = $encryption === 'ssl' ? 'smtps' : 'smtp';

        $smtpConfig = [
            'transport' => 'smtp',
            'scheme' => $scheme,
            'host' => $setting->smtp_host,
            'port' => (int) $setting->smtp_port,
            'username' => $setting->smtp_username ?: null,
            'password' => $setting->getSmtpPassword(),
            'timeout' => 15,
            'local_domain' => config('mail.mailers.smtp.local_domain', parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST)),
        ];

        if ($encryption === 'none') {
            $smtpConfig['auto_tls'] = false;
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => $smtpConfig,
        ]);

        Mail::purge('smtp');
    }

    /**
     * Return remaining cooldown seconds if user recently requested an OTP.
     */
    public function remainingCooldownSeconds(User $user): int
    {
        $latest = PasswordChangeOtp::query()
            ->where('user_id', $user->id)
            ->where('email', $user->email)
            ->latest('id')
            ->first();

        if (!$latest || !$latest->created_at) {
            return 0;
        }

        $elapsed = $latest->created_at->diffInSeconds(now(), false);
        if ($elapsed < 0 || $elapsed >= self::RESEND_COOLDOWN_SECONDS) {
            return 0;
        }

        return self::RESEND_COOLDOWN_SECONDS - (int) $elapsed;
    }

    /**
     * Generate, persist (hashed), and email a 6-digit OTP to the user's email.
     */
    public function issueAndSendOtp(
        User $user,
        EmailSecuritySetting $setting,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        bool $isForgotPassword = false
    ): PasswordChangeOtp {
        $this->applyMailerConfiguration($setting);

        $expiryMinutes = max(3, min(30, (int) ($setting->otp_expiry_minutes ?: 10)));
        $plainOtp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // Invalidate previous unconsumed OTPs for this user before creating a new one
        PasswordChangeOtp::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $otpRecord = PasswordChangeOtp::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'otp_hash' => Hash::make($plainOtp),
            'attempts' => 0,
            'expires_at' => now()->addMinutes($expiryMinutes),
            'consumed_at' => null,
            'ip_address' => $ipAddress ? substr($ipAddress, 0, 45) : null,
            'user_agent' => $userAgent ? substr($userAgent, 0, 500) : null,
            'created_at' => now(),
        ]);

        try {
            Mail::to($user->email)->send(new PasswordChangeOtpMail(
                recipientName: $user->name,
                otpCode: $plainOtp,
                expiryMinutes: $expiryMinutes,
                isTestEmail: false,
                replyToEmail: $setting->reply_to_address ?: null,
                senderFromAddress: $setting->from_address,
                senderFromName: $setting->from_name ?: 'Guru Hospital',
                isForgotPassword: $isForgotPassword,
            ));
        } catch (\Throwable $e) {
            $otpRecord->consumed_at = now();
            $otpRecord->save();

            throw new RuntimeException('Failed to deliver OTP email: ' . $e->getMessage(), 0, $e);
        }

        return $otpRecord;
    }

    /**
     * Send an administrator SMTP configuration test email.
     */
    public function sendTestEmail(EmailSecuritySetting $setting, string $recipientEmail, string $adminName): void
    {
        $this->applyMailerConfiguration($setting);

        $testCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Mail::to($recipientEmail)->send(new PasswordChangeOtpMail(
            recipientName: $adminName,
            otpCode: $testCode,
            expiryMinutes: (int) ($setting->otp_expiry_minutes ?: 10),
            isTestEmail: true,
            replyToEmail: $setting->reply_to_address ?: null,
            senderFromAddress: $setting->from_address,
            senderFromName: $setting->from_name ?: 'Guru Hospital',
        ));
    }

    /**
     * Verify the latest active OTP for the user and consume it atomically upon success.
     *
     * @return array{valid: bool, message: string}
     */
    public function verifyAndConsumeOtp(User $user, string $plainOtp, ?EmailSecuritySetting $setting = null): array
    {
        $resolvedSetting = $setting ?? EmailSecuritySetting::current();
        $maxAttempts = max(3, min(10, (int) ($resolvedSetting->otp_max_attempts ?: 5)));

        return DB::transaction(function () use ($user, $plainOtp, $maxAttempts) {
            $record = PasswordChangeOtp::query()
                ->where('user_id', $user->id)
                ->whereNull('consumed_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (!$record) {
                return ['valid' => false, 'message' => 'No active OTP found. Please request a new Email OTP.'];
            }

            if ($record->isExpired()) {
                $record->consumed_at = now();
                $record->save();

                return ['valid' => false, 'message' => 'Your Email OTP has expired. Please request a new code.'];
            }

            if ($record->attempts >= $maxAttempts) {
                $record->consumed_at = now();
                $record->save();

                return ['valid' => false, 'message' => 'Maximum OTP verification attempts exceeded. Please request a new OTP.'];
            }

            if (!Hash::check($plainOtp, $record->otp_hash)) {
                $record->attempts = $record->attempts + 1;
                if ($record->attempts >= $maxAttempts) {
                    $record->consumed_at = now();
                }
                $record->save();

                $remaining = max(0, $maxAttempts - $record->attempts);
                $hint = $remaining > 0
                    ? "Invalid Email OTP. {$remaining} attempt(s) remaining."
                    : 'Maximum OTP verification attempts exceeded. Please request a new OTP.';

                return ['valid' => false, 'message' => $hint];
            }

            $record->consumed_at = now();
            $record->save();

            return ['valid' => true, 'message' => 'OTP verified.'];
        });
    }

    /**
     * Invalidate all other browser/device sessions for the user while keeping the current session signed in.
     */
    public function logoutOtherSessions(User $user, Request $request): int
    {
        $newVersion = $user->rotateSessionVersion();

        if ($request->hasSession()) {
            $currentSessionId = $request->session()->getId();
            $request->session()->put('auth_session_version', $newVersion);
            $request->session()->regenerate();

            if (config('session.driver') === 'database') {
                $sessionTable = (string) config('session.table', 'sessions');
                if (Schema::hasTable($sessionTable)) {
                    DB::table($sessionTable)
                        ->where('user_id', $user->id)
                        ->where('id', '!=', $currentSessionId)
                        ->delete();
                }
            }
        }

        return $newVersion;
    }
}
