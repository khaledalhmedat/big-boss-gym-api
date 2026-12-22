<?php

namespace App\Support\Time;

use Carbon\CarbonImmutable;

/** "Now" and "today" in the gym's timezone (config api.gym.timezone), not the server's. */
class GymClock
{
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('api.gym.timezone'));
    }

    /** Today's date as YYYY-MM-DD. */
    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /** The UTC instant a gym day starts: "2026-12-23" → 2026-12-22 22:00 UTC (Damascus is UTC+2/+3). */
    public static function startOfDayUtc(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, config('api.gym.timezone'))->startOfDay()->utc();
    }

    /** The gym date of a stored timestamp (a string from the database is UTC). */
    public static function dateOf(\DateTimeInterface|string $instant): string
    {
        $utc = is_string($instant) ? CarbonImmutable::parse($instant, 'UTC') : CarbonImmutable::instance($instant);

        return $utc->setTimezone(config('api.gym.timezone'))->toDateString();
    }
}
