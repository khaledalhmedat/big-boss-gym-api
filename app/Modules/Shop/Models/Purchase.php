<?php

namespace App\Modules\Shop\Models;

use App\Modules\Shop\Enums\Currency;
use App\Modules\Shop\Enums\PurchaseStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    protected $table = 'purchases';

    protected $guarded = ['id'];

    /** Σ qty × unit_cost in the purchase currency (lines must be loaded). */
    public function total(): string
    {
        return $this->lines->reduce(fn (string $sum, PurchaseLine $line) => bcadd($sum, bcmul((string) $line->qty, $line->unit_cost, 2), 2), '0.00');
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'currency' => Currency::class,
            'rate' => 'decimal:2',
            'status' => PurchaseStatus::class,
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class, 'purchase_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class, 'purchase_id');
    }
}
