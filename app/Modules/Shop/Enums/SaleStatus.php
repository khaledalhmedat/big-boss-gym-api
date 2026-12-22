<?php

namespace App\Modules\Shop\Enums;

enum SaleStatus: string
{
    case Completed = 'completed';
    case Voided = 'voided';
}
