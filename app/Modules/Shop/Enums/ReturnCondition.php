<?php

namespace App\Modules\Shop\Enums;

/** resaleable goes back to sellable stock, defective to the defective stock. */
enum ReturnCondition: string
{
    case Resaleable = 'resaleable';
    case Defective = 'defective';
}
