<?php

namespace App\Modules\Shop\Models;

use App\Modules\Gym\Enums\PaymentMethod;
use App\Modules\Shop\Enums\Currency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPayment extends Model
{
    protected $table = 'supplier_payments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'pay_currency' => Currency::class,
            'settle_currency' => Currency::class,
            'amount' => 'decimal:2',
            'settled' => 'decimal:2',
            'rate' => 'decimal:2',
            'method' => PaymentMethod::class,
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }
}
