<?php

namespace App\Modules\Core\Contracts;

use App\Modules\Core\Models\User;

/**
 * Lets Core expose `player_id` in GET /me without depending on the Gym module.
 * Gym (F03) binds the real implementation; until then the null resolver is used.
 */
interface PlayerIdResolver
{
    public function forUser(User $user): ?int;
}
