<?php

namespace App\Modules\Shop\Models;

use App\Modules\Core\Models\User;
use App\Modules\Shop\Enums\Bucket;
use App\Modules\Shop\Enums\MovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only stock ledger row (the database refuses updates and deletes). */
class StockMovement extends Model
{
    protected $table = 'stock_movements';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'bucket' => Bucket::class,
            'qty' => 'integer',
            'qty_after' => 'integer',
            'unit_cost_usd' => 'decimal:4',
            'created_at' => 'datetime',
        ];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class, 'variant_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
