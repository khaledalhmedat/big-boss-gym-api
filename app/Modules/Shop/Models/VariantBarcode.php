<?php

namespace App\Modules\Shop\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VariantBarcode extends Model
{
    protected $table = 'shop_variant_barcodes';

    protected $guarded = ['id'];

    public $timestamps = false;

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class, 'variant_id');
    }
}
