<?php

namespace App\Support;

class CsvSanitizer
{
    /**
     * Prefix untrusted string values starting with spreadsheet formula triggers to prevent CSV formula injection.
     */
    public static function cell(mixed $value): mixed
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }

        if (preg_match('/^[\x00-\x20]*[=+\-@]|^[\t\r\n]/', $value)) {
            if (preg_match('/^-[0-9]+(?:\.[0-9]+)?\z/', $value)) {
                return $value;
            }

            return "'".$value;
        }

        return $value;
    }

    /**
     * @param  array<int|string, mixed>  $row
     * @return array<int|string, mixed>
     */
    public static function row(array $row): array
    {
        return array_map([self::class, 'cell'], $row);
    }
}
