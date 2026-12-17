<?php

namespace App\Modules\Core\Events;

use App\Modules\Core\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after a coach or player redeems an activation code.
 * Gym listens to flip the member's account_status to `active` (F03).
 */
final class AccountActivated implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
