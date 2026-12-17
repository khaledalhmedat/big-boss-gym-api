<?php

namespace App\Support\Phone;

/**
 * Canonical phone form used for storage and lookup, so "0944 123-456",
 * "٠٩٤٤١٢٣٤٥٦" and "0944123456" are the same account.
 */
final class PhoneNumber
{
    /** Valid canonical form: optional leading +, then 9 to 15 digits. */
    public const PATTERN = '/^\+?[0-9]{9,15}$/';

    public static function normalize(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        // Arabic-Indic (٠-٩) and Extended Arabic-Indic / Persian (۰-۹) digits → ASCII.
        $value = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        $value = preg_replace('/[\s\-().\x{200E}\x{200F}]/u', '', trim($value)) ?? $value;

        if (str_starts_with($value, '00')) {
            $value = '+'.substr($value, 2);
        }

        return $value;
    }
}
