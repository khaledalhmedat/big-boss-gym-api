<?php

namespace App\Modules\Shop\Models;

use App\Modules\Shop\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;

/** One row per status change of an order. */
class OrderHistory extends Model
{
    protected $table = 'order_history';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
        ];
    }
}
