<?php

namespace App\Modules\Gym\Enums;

enum ProgramRequestType: string
{
    case Training = 'training';
    case Nutrition = 'nutrition';
}
