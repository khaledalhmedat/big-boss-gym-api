<?php

namespace App\Modules\Shop\Enums;

/** Which stock a movement touches. */
enum Bucket: string
{
    case Sellable = 'sellable';
    case Defective = 'defective';
    case Reserved = 'reserved';
}
