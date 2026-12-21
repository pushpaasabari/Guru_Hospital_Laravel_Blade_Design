<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappMessageLog extends Model
{
    public const CATEGORY_DISCHARGE = 'discharge_intimation';
    public const CATEGORY_FOLLOW_UP = 'follow_up_reminder';
    public const CATEGORY_GREETING = 'greeting';
    public const CATEGORY_CUSTOM = 'custom';

    public const CATEGORIES = [
        self::CATEGORY_DISCHARGE,
        self::CATEGORY_FOLLOW_UP,
        self::CATEGORY_GREETING,
        self::CATEGORY_CUSTOM,
    ];

    protected $fillable = [
        'user_id',
        'admission_id',
        'patient_name',
        'phone_raw',
        'phone_normalized',
        'category',
        'message_text',
        'source',
        'delivery_mode',
        'status',
        'wa_message_id',
        'attachment_name',
        'attachment_path',
        'attachment_mime',
        'error_message',
        'launched_at',
    ];

    protected function casts(): array
    {
        return [
            'launched_at' => 'datetime',
        ];
    }

    public static function normalizeIndianPhone(?string $raw): string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw) ?? '';
        if ($digits === '') {
            return '';
        }

        // Strip single leading trunk zero (e.g. 09876543210 -> 9876543210)
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        // Standard 10-digit Indian mobile -> prepend 91
        if (strlen($digits) === 10) {
            return '91' . $digits;
        }

        // Already includes country code (11 to 15 digits)
        if (strlen($digits) >= 11 && strlen($digits) <= 15) {
            return $digits;
        }

        return '';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function isImageAttachment(): bool
    {
        $mime = strtolower((string) $this->attachment_mime);
        if (in_array($mime, ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'], true)) {
            return true;
        }

        $ext = strtolower(pathinfo((string) $this->attachment_name, PATHINFO_EXTENSION));
        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);
    }
}
