<?php

namespace App\Modules\Shop\Enums;

/** Currencies the shop works with. Exchange rates are SYP per 1 USD. */
enum Currency: string
{
    case SYP = 'SYP';
    case USD = 'USD';
}
