<?php

namespace App\Modules\Gym\Enums;

enum ProgramRequestStatus: string
{
    case Pending = 'pending';
    case Rejected = 'rejected';
    case Fulfilled = 'fulfilled';
}
