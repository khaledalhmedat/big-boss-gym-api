<?php

use Illuminate\Support\Facades\Schedule;

// Housekeeping: stored idempotent responses older than the TTL, and expired Sanctum tokens.
Schedule::command('model:prune')->daily()->onOneServer();
Schedule::command('sanctum:prune-expired --hours=24')->daily()->onOneServer();

// F04: subscriptions that ended yesterday become "expired", just after midnight gym time.
Schedule::command('subscriptions:expire')->dailyAt('00:05')->timezone(config('api.gym.timezone'))->onOneServer();

// F12: subscription expiry reminders (7 days, 3 days, last day, day after), every morning gym time.
Schedule::command('subscriptions:remind')->dailyAt('09:00')->timezone(config('api.gym.timezone'))->onOneServer();
