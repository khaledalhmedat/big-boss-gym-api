<?php

namespace App\Modules\Gym\Policies;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\MemberTrainingProgram;
use App\Modules\Gym\Models\TrainingProgram;

/**
 * What a player may do with a program under /me (self-training).
 *
 * - manage: edit days and exercises — only a program the player built for themselves.
 *   The club's programs and programs from a coach are read-only for players.
 * - train: log workouts on it — their own program, or one they have been assigned.
 *
 * A denied check renders as 403 forbidden.
 */
class TrainingProgramPolicy
{
    public function manage(User $user, TrainingProgram $program): bool
    {
        $memberId = self::memberId($user);

        return $memberId !== null && $program->owner_member_id === $memberId;
    }

    public function train(User $user, TrainingProgram $program): bool
    {
        $memberId = self::memberId($user);

        if ($memberId === null) {
            return false;
        }

        return $program->owner_member_id === $memberId
            || MemberTrainingProgram::query()->where('member_id', $memberId)->where('training_program_id', $program->id)->exists();
    }

    /** The member row behind a player account (null for staff or an unlinked account). */
    public static function memberId(User $user): ?int
    {
        $id = Member::query()->where('user_id', $user->id)->value('id');

        return $id === null ? null : (int) $id;
    }
}
