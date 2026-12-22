<?php

namespace App\Modules\Shop\Enums;

/** How the customer will pay for an order. Only cash on delivery for now. */
enum OrderPayment: string
{
    case Cod = 'cod';
}
