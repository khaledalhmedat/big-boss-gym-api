<?php

namespace App\Modules\Gym\Events;

use App\Modules\Gym\Models\ProgramRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A program request was rejected. F12 notifies the player (program_request_rejected, data.request_id).
 */
class ProgramRequestRejected implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly ProgramRequest $request) {}
}
