<?php

namespace App\Modules\Core\Enums;

enum UserStatus: string
{
    /** Created by staff, waiting for the owner to redeem the activation code. */
    case Invited = 'invited';
    case Active = 'active';
    case Disabled = 'disabled';
}
