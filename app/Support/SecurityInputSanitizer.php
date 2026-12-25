<?php

namespace App\Support;

class SecurityInputSanitizer
{
    /**
     * Remove ASCII control characters (including CR/LF/null bytes) and HTML tags, then trim and optionally truncate.
     */
    public static function cleanText(?string $value, ?int $maxLength = null): string
    {
        if ($value === null) {
            return '';
        }

        $noControl = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        $stripped = strip_tags($noControl);
        $collapsed = trim(preg_replace('/\s+/u', ' ', $stripped) ?? '');

        if ($maxLength !== null && $maxLength > 0) {
            return mb_substr($collapsed, 0, $maxLength, 'UTF-8');
        }

        return $collapsed;
    }

    /**
     * Clean optional single-line text, returning null when blank after sanitization.
     */
    public static function cleanNullableText(?string $value, ?int $maxLength = null): ?string
    {
        $cleaned = self::cleanText($value, $maxLength);
        return $cleaned !== '' ? $cleaned : null;
    }

    /**
     * Strip unsafe control bytes and HTML tags while preserving line breaks (\n), then trim and optionally truncate.
     */
    public static function cleanMultilineText(?string $value, ?int $maxLength = null): string
    {
        if ($value === null) {
            return '';
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $value);
        $noControl = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $normalized) ?? '';
        $stripped = strip_tags($noControl);
        $cleaned = trim(preg_replace("/\n{3,}/", "\n\n", $stripped) ?? '');

        if ($maxLength !== null && $maxLength > 0) {
            return mb_substr($cleaned, 0, $maxLength, 'UTF-8');
        }

        return $cleaned;
    }

    /**
     * Clean optional multi-line text, returning null when blank after sanitization.
     */
    public static function cleanNullableMultilineText(?string $value, ?int $maxLength = null): ?string
    {
        $cleaned = self::cleanMultilineText($value, $maxLength);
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
