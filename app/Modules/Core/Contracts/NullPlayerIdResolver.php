<?php

namespace App\Modules\Core\Contracts;

use App\Modules\Core\Models\User;

final class NullPlayerIdResolver implements PlayerIdResolver
{
    public function forUser(User $user): ?int
    {
        return null;
    }
}
