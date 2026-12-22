<?php

namespace App\Modules\Shop\Enums;

enum StocktakeType: string
{
    case Initial = 'initial';
    case Periodic = 'periodic';
}
