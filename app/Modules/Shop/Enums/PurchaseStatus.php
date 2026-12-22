<?php

namespace App\Modules\Shop\Enums;

enum PurchaseStatus: string
{
    case Open = 'open';
    case Partial = 'partial';
    case Received = 'received';
    case Cancelled = 'cancelled';
}
