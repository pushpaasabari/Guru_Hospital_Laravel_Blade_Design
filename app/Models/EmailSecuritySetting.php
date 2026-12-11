<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class EmailSecuritySetting extends Model
{
    public const CACHE_KEY = 'guru:email_security_setting.current';
    public const ENCRYPTIONS = ['tls', 'ssl', 'none'];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    protected $fillable = [
        'mailer',
        'smtp_host',
        'smtp_port',
        'smtp_encryption',
        'smtp_username',
        'smtp_password_encrypted',
        'from_address',
        'from_name',
        'reply_to_address',
        'allow_password_change',
        'otp_expiry_minutes',
        'otp_max_attempts',
        'last_test_status',
        'last_test_message',
        'last_tested_at',
        'updated_by',
    ];

    protected $hidden = [
        'smtp_password_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'smtp_port' => 'integer',
            'allow_password_change' => 'boolean',
            'otp_expiry_minutes' => 'integer',
            'otp_max_attempts' => 'integer',
            'last_tested_at' => 'datetime',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        return Cache::remember(self::CACHE_KEY, now()->addHours(12), function () {
            $existing = static::query()->first();
            if ($existing) {
                return $existing;
            }

            return static::create([
                'mailer' => 'smtp',
                'smtp_port' => 587,
                'smtp_encryption' => 'tls',
                'from_name' => (string) (config('mail.from.name') ?: config('app.name', 'Guru Hospital')),
                'allow_password_change' => false,
                'otp_expiry_minutes' => 10,
                'otp_max_attempts' => 5,
            ]);
        });
    }

    public function setSmtpPassword(?string $plain): void
    {
        if ($plain === null || $plain === '') {
            $this->smtp_password_encrypted = null;
            return;
        }

        $this->smtp_password_encrypted = Crypt::encryptString($plain);
    }

    public function getSmtpPassword(): ?string
    {
        if (!$this->smtp_password_encrypted) {
            return null;
        }

        try {
            $plain = Crypt::decryptString($this->smtp_password_encrypted);
            return $plain !== '' ? $plain : null;
        } catch (DecryptException) {
            return null;
        }
    }

    public function hasSmtpPassword(): bool
    {
        return $this->getSmtpPassword() !== null;
    }

    public function hasCompleteSmtpCredentials(): bool
    {
        return trim((string) $this->smtp_host) !== ''
            && (int) $this->smtp_port > 0
            && trim((string) $this->from_address) !== '';
    }

    /**
     * Build a non-secret representation for Inertia props (never exposes encrypted password).
     *
     * @return array<string, mixed>
     */
    public function toSafeArray(): array
    {
        return [
            'mailer' => $this->mailer ?: 'smtp',
            'smtp_host' => $this->smtp_host ?? '',
            'smtp_port' => (int) ($this->smtp_port ?: 587),
            'smtp_encryption' => $this->smtp_encryption ?: 'tls',
            'smtp_username' => $this->smtp_username ?? '',
            'has_smtp_password' => $this->hasSmtpPassword(),
            'from_address' => $this->from_address ?? '',
            'from_name' => $this->from_name ?: 'Guru Hospital',
            'reply_to_address' => $this->reply_to_address ?? '',
            'allow_password_change' => (bool) $this->allow_password_change,
            'otp_expiry_minutes' => (int) ($this->otp_expiry_minutes ?: 10),
            'otp_max_attempts' => (int) ($this->otp_max_attempts ?: 5),
            'is_smtp_configured' => $this->hasCompleteSmtpCredentials(),
            'last_test_status' => $this->last_test_status,
            'last_test_message' => $this->last_test_message,
            'last_tested_at' => $this->last_tested_at?->toIso8601String(),
        ];
    }
}
