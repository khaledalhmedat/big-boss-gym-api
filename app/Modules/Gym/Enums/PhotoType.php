<?php

namespace App\Modules\Gym\Enums;

enum PhotoType: string
{
    case Before = 'before';
    case Progress = 'progress';
    case After = 'after';
}
