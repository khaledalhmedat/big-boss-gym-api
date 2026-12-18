<?php

namespace App\Modules\Gym\Enums;

/** pending until the player redeems the activation code. */
enum MemberAccountStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
}
