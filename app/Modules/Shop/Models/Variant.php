<?php

namespace App\Modules\Shop\Models;

use App\Modules\Shop\Enums\Currency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A sellable item (size / weight / flavor / color of a product) with its stock balances. */
class Variant extends Model
{
    protected $table = 'shop_variants';

    protected $guarded = ['id'];

    /** "Whey Protein — 2 kg / Chocolate": product name + its options. */
    public function label(): string
    {
        $options = array_filter([$this->size, $this->weight, $this->flavor, $this->color]);

        return trim($this->product->name.($options ? ' — '.implode(' / ', $options) : ''));
    }

    /** What can still be sold: sellable minus what orders have reserved. */
    public function available(): int
    {
        return max(0, $this->qty_sellable - $this->qty_reserved);
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'price_currency' => Currency::class,
            'active' => 'boolean',
            'qty_sellable' => 'integer',
            'qty_defective' => 'integer',
            'qty_reserved' => 'integer',
            'avg_cost_usd' => 'decimal:4',
            'last_seq' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(VariantBarcode::class, 'variant_id');
    }
}
