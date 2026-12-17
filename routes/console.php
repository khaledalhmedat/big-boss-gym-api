<?php

use Illuminate\Support\Facades\Schedule;

// Housekeeping: stored idempotent responses older than the TTL, and expired Sanctum tokens.
Schedule::command('model:prune')->daily()->onOneServer();
Schedule::command('sanctum:prune-expired --hours=24')->daily()->onOneServer();
