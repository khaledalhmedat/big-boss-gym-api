<?php

namespace App\Modules\Shop\Enums;

enum StocktakeStatus: string
{
    case Open = 'open';
    case Posted = 'posted';
    case Cancelled = 'cancelled';
}
