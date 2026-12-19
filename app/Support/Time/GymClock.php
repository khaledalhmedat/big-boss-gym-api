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
}
