<?php

namespace App\Modules\Shop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StocktakeLine extends Model
{
    protected $table = 'stocktake_lines';

    protected $guarded = ['id'];

    public $timestamps = false;

    /** counted − system_qty, or null while not counted. */
    public function diff(): ?int
    {
        return $this->counted === null ? null : $this->counted - $this->system_qty;
    }

    protected function casts(): array
    {
        return [
            'system_qty' => 'integer',
            'counted' => 'integer',
        ];
    }

    public function stocktake(): BelongsTo
    {
        return $this->belongsTo(Stocktake::class, 'stocktake_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class, 'variant_id');
    }
}
