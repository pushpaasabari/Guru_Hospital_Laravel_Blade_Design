<?php

namespace App\Support;

class SecurityInputSanitizer
{
    /**
     * Remove ASCII control characters (including CR/LF/null bytes) and HTML tags, then trim.
     */
    public static function cleanText(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $noControl = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        $stripped = strip_tags($noControl);
        $collapsed = preg_replace('/\s+/u', ' ', $stripped) ?? '';

        return trim($collapsed);
    }

    /**
     * Clean optional text, returning null when blank after sanitization.
     */
    public static function cleanNullableText(?string $value): ?string
    {
        $cleaned = self::cleanText($value);
        return $cleaned !== '' ? $cleaned : null;
    }

    /**
     * Sanitize an SMTP hostname (strips schemes, paths, control chars, tags, and extra spaces).
     */
    public static function sanitizeHost(?string $value): string
    {
        $cleaned = self::cleanText($value);
        $cleaned = preg_replace('#^https?://#i', '', $cleaned) ?? $cleaned;
        $cleaned = explode('/', $cleaned)[0] ?? '';
        $cleaned = preg_replace('/\s+/', '', $cleaned) ?? '';

        return mb_strtolower(trim($cleaned, " \t\n\r\0\x0B."), 'UTF-8');
    }

    /**
     * Sanitize an email address, stripping header-injection control bytes and HTML tags.
     */
    public static function sanitizeEmail(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $noControl = preg_replace('/[\x00-\x1F\x7F\s]+/u', '', strip_tags($value)) ?? '';
        $filtered = filter_var($noControl, FILTER_SANITIZE_EMAIL);

        return mb_strtolower(trim((string) $filtered), 'UTF-8');
    }

    /**
     * Strip header-injection characters from secret strings (SMTP/account passwords) without mangling valid symbols.
     */
    public static function sanitizeSecret(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $cleaned = str_replace(["\0", "\r", "\n"], '', $value);

        return $cleaned !== '' ? $cleaned : null;
    }

    /**
     * Sanitize numeric port input safely.
     */
    public static function sanitizeInt(mixed $value, int $default = 0): int
    {
        if (is_int($value)) {
            return $value;
        }

        $digits = preg_replace('/[^\d-]+/', '', (string) $value) ?? '';
        if ($digits === '' || $digits === '-') {
            return $default;
        }

        return (int) $digits;
    }

    /**
     * Extract numeric digits from a user-entered OTP code.
     */
    public static function sanitizeOtp(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        return preg_replace('/\D+/', '', $value) ?? '';
    }
}
