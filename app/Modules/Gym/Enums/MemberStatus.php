<?php

namespace App\Modules\Gym\Enums;

enum MemberStatus: string
{
    case Active = 'active';
    case Frozen = 'frozen';
}
