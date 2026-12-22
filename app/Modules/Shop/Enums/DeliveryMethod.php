<?php

namespace App\Modules\Shop\Enums;

/** pickup = collected at the gym; delivery = sent to one of the customer's addresses. */
enum DeliveryMethod: string
{
    case Pickup = 'pickup';
    case Delivery = 'delivery';
}
