<?php

namespace App\Modules\Gym\Enums;

enum AppointmentType: string
{
    case PersonalTraining = 'personal_training';
    case Assessment = 'assessment';
    case FollowUp = 'follow_up';
}
