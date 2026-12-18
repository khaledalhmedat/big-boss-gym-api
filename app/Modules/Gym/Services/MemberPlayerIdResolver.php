<?php

namespace App\Modules\Gym\Services;

use App\Modules\Core\Contracts\PlayerIdResolver;
use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\Member;

/** Gives GET /me the player's id (members.id). */
class MemberPlayerIdResolver implements PlayerIdResolver
{
    public function forUser(User $user): ?int
    {
        return Member::query()->where('user_id', $user->id)->value('id');
    }
}
