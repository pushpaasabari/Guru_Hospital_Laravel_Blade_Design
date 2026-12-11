<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class DatabaseBackupSetting extends Model
{
    protected $fillable = [
        'enabled',
        'email_delivery_enabled',
        'auth_mode',
        'schedule_time',
        'schedule_timezone',
        'email_recipients',
        'backup_password_encrypted',
        'password_hint',
        'include_checksum_in_email',
        'local_retention_days',
        'drive_retention_days',
        'google_client_id',
        'google_client_secret_encrypted',
        'google_refresh_token_encrypted',
        'google_service_account_encrypted',
        'google_connected_email',
        'google_folder_id',
        'google_subfolder_name',
        'last_run_at',
        'last_success_at',
        'last_error',
        'updated_by',
    ];

    protected $hidden = [
        'backup_password_encrypted',
        'google_client_secret_encrypted',
        'google_refresh_token_encrypted',
        'google_service_account_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'email_delivery_enabled' => 'boolean',
            'include_checksum_in_email' => 'boolean',
            'local_retention_days' => 'integer',
            'drive_retention_days' => 'integer',
            'last_run_at' => 'datetime',
            'last_success_at' => 'datetime',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        $existing = static::query()->first();
        if ($existing) {
            return $existing;
        }

        return static::create([
            'enabled' => (bool) config('backup.enabled', true),
            'email_delivery_enabled' => (bool) config('backup.email_delivery_enabled', true),
            'include_checksum_in_email' => true,
            'auth_mode' => 'email',
            'schedule_time' => (string) config('backup.schedule_time', '02:00'),
            'schedule_timezone' => (string) config('backup.schedule_timezone', 'Asia/Kolkata'),
            'email_recipients' => trim((string) config('backup.email_recipients', '')) ?: null,
            'local_retention_days' => (int) config('backup.local_retention_days', 14),
            'drive_retention_days' => (int) config('backup.local_retention_days', 14),
        ]);
    }

    public function setBackupPassword(?string $plain): void
    {
        $trimmed = trim((string) $plain);
        $this->backup_password_encrypted = $trimmed !== '' ? Crypt::encryptString($trimmed) : null;
    }

    public function getBackupPassword(): ?string
    {
        return $this->decryptNullable($this->backup_password_encrypted);
    }

    public function hasBackupPassword(): bool
    {
        return $this->getBackupPassword() !== null;
    }

    /**
     * Parse configured recipient email addresses into a unique normalized list.
     *
     * @return list<string>
     */
    public function parsedEmailRecipients(): array
    {
        $raw = trim((string) $this->email_recipients);
        if ($raw === '') {
            return [];
        }

        $parts = preg_split('/[\s,;]+/', $raw) ?: [];
        $valid = [];

        foreach ($parts as $part) {
            $email = mb_strtolower(trim($part));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $valid[$email] = $email;
            }
        }

        return array_values($valid);
    }

    public function isEmailDeliveryConfigured(?EmailSecuritySetting $emailSetting = null): bool
    {
        $smtp = $emailSetting ?? EmailSecuritySetting::current();

        return $this->hasBackupPassword()
            && count($this->parsedEmailRecipients()) > 0
            && $smtp->hasCompleteSmtpCredentials();
    }

    public function toSafeArray(?EmailSecuritySetting $emailSetting = null): array
    {
        $smtp = $emailSetting ?? EmailSecuritySetting::current();
        $recipients = $this->parsedEmailRecipients();
        $hasPassword = $this->hasBackupPassword();

        $blocker = null;
        if (!$this->enabled) {
            $blocker = 'Automated daily backups are currently paused.';
        } elseif (!$hasPassword) {
            $blocker = 'Archive Protection Password is not set — auto backups cannot encrypt ZIP files until configured.';
        } elseif ($this->email_delivery_enabled && count($recipients) === 0) {
            $blocker = 'No backup recipient email address is saved; backups will save locally only.';
        } elseif ($this->email_delivery_enabled && !$smtp->hasCompleteSmtpCredentials()) {
            $blocker = 'SMTP mailer credentials are incomplete; backups will save locally only until SMTP is configured.';
        }

        $heartbeat = null;
        try {
            $rawBeat = \Illuminate\Support\Facades\Cache::get(\App\Services\DatabaseBackupService::CACHE_SCHEDULER_HEARTBEAT);
            $heartbeat = is_string($rawBeat) && $rawBeat !== '' ? $rawBeat : null;
        } catch (\Throwable) {
            $heartbeat = null;
        }

        return [
            'enabled' => (bool) $this->enabled,
            'email_delivery_enabled' => (bool) $this->email_delivery_enabled,
            'schedule_time' => $this->schedule_time ?: '02:00',
            'schedule_timezone' => $this->schedule_timezone ?: 'Asia/Kolkata',
            'email_recipients' => implode(', ', $recipients),
            'recipients_count' => count($recipients),
            'has_backup_password' => $hasPassword,
            'password_hint' => $this->password_hint ?? '',
            'include_checksum_in_email' => (bool) $this->include_checksum_in_email,
            'local_retention_days' => (int) $this->local_retention_days,
            'is_smtp_configured' => $smtp->hasCompleteSmtpCredentials(),
            'smtp_from_address' => $smtp->from_address ?? '',
            'smtp_host' => $smtp->smtp_host ?? '',
            'is_email_configured' => $this->isEmailDeliveryConfigured($smtp),
            'scheduler_last_seen_at' => $heartbeat,
            'auto_backup_blocker' => $blocker,
            'last_run_at' => $this->last_run_at?->toIso8601String(),
            'last_success_at' => $this->last_success_at?->toIso8601String(),
            'last_error' => $this->last_error,
        ];
    }

    private function decryptNullable(?string $encrypted): ?string
    {
        if (!$encrypted) {
            return null;
        }

        try {
            $plain = Crypt::decryptString($encrypted);
            return trim($plain) !== '' ? $plain : null;
        } catch (DecryptException) {
            return null;
        }
    }
}
