<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\Variant;
use App\Support\Http\Resources\ApiResource;
use App\Support\Money;
use Illuminate\Http\Request;

/**
 * The admin "variant" with stock balances and average cost.
 *
 * @mixin Variant
 */
class VariantResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'product_name' => $this->product->name,
            'label' => $this->label(),
            'sku' => $this->sku,
            'barcodes' => $this->barcodes->pluck('code')->values(),
            'size' => $this->size,
            'weight' => $this->weight,
            'flavor' => $this->flavor,
            'color' => $this->color,
            'price' => $this->price,
            'price_currency' => $this->price_currency->value,
            'active' => $this->active,
            'qty_sellable' => $this->qty_sellable,
            'qty_defective' => $this->qty_defective,
            'qty_reserved' => $this->qty_reserved,
            'avg_cost_usd' => Money::round($this->avg_cost_usd),
        ];
    }
}
