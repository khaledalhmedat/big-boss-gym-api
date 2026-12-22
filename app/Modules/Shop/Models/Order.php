<?php

namespace App\Modules\Shop\Models;

use App\Modules\Core\Models\User;
use App\Modules\Shop\Enums\Currency;
use App\Modules\Shop\Enums\DeliveryMethod;
use App\Modules\Shop\Enums\OrderPayment;
use App\Modules\Shop\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A customer's store order (F14), processed by the admin (F16). */
class Order extends Model
{
    protected $table = 'orders';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'delivery_method' => DeliveryMethod::class,
            'payment_method' => OrderPayment::class,
            'address' => 'array',
            'currency' => Currency::class,
            'rate' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class, 'order_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(OrderHistory::class, 'order_id')->orderBy('id');
    }
}
