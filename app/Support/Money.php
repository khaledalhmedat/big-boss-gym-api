<?php

namespace App\Support;

/**
 * Money is always handled as a decimal string ("125000.00"), never as a float.
 * Calculations use bcmath at high precision and are then rounded half-up.
 */
class Money
{
    /** Validation rule for an amount sent by the app: up to 12 digits and 2 decimals. */
    public const RULE = 'regex:/^\d{1,12}(\.\d{1,2})?$/';

    /** Precision used in the middle of a calculation, before rounding. */
    private const WORK_SCALE = 10;

    /** "125000" or 125000.5 → "125000.00" / "125000.50" */
    public static function of(string|int|float $value): string
    {
        return bcadd((string) $value, '0', 2);
    }

    /** Rounds half away from zero: 1.005 → 1.01, -1.005 → -1.01. */
    public static function round(string $value, int $scale = 2): string
    {
        $half = '0.'.str_repeat('0', $scale).'5';

        return str_starts_with($value, '-') ? bcsub($value, $half, $scale) : bcadd($value, $half, $scale);
    }

    /** a × b, rounded. */
    public static function mul(string $a, string $b, int $scale = 2): string
    {
        return self::round(bcmul($a, $b, self::WORK_SCALE), $scale);
    }

    /**
     * Converts between SYP and USD with a rate in SYP per 1 USD.
     * USD → SYP multiplies, SYP → USD divides; same currency returns the amount.
     */
    public static function convert(string $amount, string $from, string $to, string $rate, int $scale = 2): string
    {
        if ($from === $to) {
            return self::round(bcadd($amount, '0', self::WORK_SCALE), $scale);
        }

        return $from === 'USD'
            ? self::round(bcmul($amount, $rate, self::WORK_SCALE), $scale)
            : self::round(bcdiv($amount, $rate, self::WORK_SCALE), $scale);
    }
}
