<?php

namespace App\Modules\Shop\Models;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Enums\PaymentMethod;
use App\Modules\Shop\Enums\Currency;
use App\Modules\Shop\Enums\SaleStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $table = 'sales';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'sold_at' => 'datetime',
            'currency' => Currency::class,
            'rate' => 'decimal:2',
            'total' => 'decimal:2',
            'status' => SaleStatus::class,
            'voided_at' => 'datetime',
            'method' => PaymentMethod::class,
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class, 'sale_id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class, 'sale_id');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }
}
