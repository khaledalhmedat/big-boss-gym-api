<?php

namespace App\Modules\Gym\Events;

use App\Modules\Gym\Models\ProgramRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A player asked for a program. F12 notifies every coach and admin (program_request_created, data.request_id).
 */
class ProgramRequestCreated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly ProgramRequest $request) {}
}
