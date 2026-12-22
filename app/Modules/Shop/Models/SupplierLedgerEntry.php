<?php

namespace App\Modules\Shop\Models;

use App\Modules\Shop\Enums\Currency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only: what we owe a supplier. debit raises the debt, credit lowers it. */
class SupplierLedgerEntry extends Model
{
    protected $table = 'supplier_ledger';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'currency' => Currency::class,
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }
}
