<?php

namespace App\Support;

/**
 * Money is always handled as a decimal string with 2 places ("125000.00"), never as a float.
 * Calculations use bcmath.
 */
class Money
{
    /** Validation rule for an amount sent by the app: up to 12 digits and 2 decimals. */
    public const RULE = 'regex:/^\d{1,12}(\.\d{1,2})?$/';

    /** "125000" or 125000.5 → "125000.00" / "125000.50" */
    public static function of(string|int|float $value): string
    {
        return bcadd((string) $value, '0', 2);
    }
}
