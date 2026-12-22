<?php

namespace App\Modules\Shop\Enums;

/**
 * pending → confirmed → ready → delivered.
 * Cancelling is allowed from pending, confirmed or ready; delivered and cancelled are final.
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function canMoveTo(self $next): bool
    {
        return match ($next) {
            self::Confirmed => $this === self::Pending,
            self::Ready => $this === self::Confirmed,
            self::Delivered => $this === self::Ready,
            self::Cancelled => in_array($this, [self::Pending, self::Confirmed, self::Ready], true),
            self::Pending => false,
        };
    }
}
