<?php

namespace App\Modules\Gym\Events;

use App\Modules\Gym\Models\MemberTrainingProgram;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A training program was assigned to a player. F12 sends the player a
 * "training_assigned" notification from this; F11 marks request_id fulfilled.
 */
class TrainingProgramAssigned implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly MemberTrainingProgram $assignment) {}
}
