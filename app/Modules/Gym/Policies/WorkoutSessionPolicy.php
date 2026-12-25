<?php

namespace App\Modules\Gym\Policies;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\WorkoutSession;

/** A player may change only their own workout sessions (another player's → 403). */
class WorkoutSessionPolicy
{
    public function manage(User $user, WorkoutSession $session): bool
    {
        $memberId = TrainingProgramPolicy::memberId($user);

        return $memberId !== null && $session->member_id === $memberId;
    }
}
