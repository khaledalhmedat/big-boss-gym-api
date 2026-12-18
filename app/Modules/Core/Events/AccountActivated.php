<?php

namespace App\Modules\Core\Events;

use App\Modules\Core\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired when a coach or player redeems an activation code, inside the activation
 * transaction: if a listener fails, the whole activation is rolled back.
 * Gym listens to set the member's account_status to `active` (F03).
 */
final class AccountActivated
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
