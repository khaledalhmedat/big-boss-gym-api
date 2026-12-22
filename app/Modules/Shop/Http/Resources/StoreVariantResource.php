<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\Variant;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The customer's variant: no cost and no stock buckets, only what can be bought.
 *
 * @mixin Variant
 */
class StoreVariantResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'sku' => $this->sku,
            'size' => $this->size,
            'weight' => $this->weight,
            'flavor' => $this->flavor,
            'color' => $this->color,
            'price' => $this->price,
            'price_currency' => $this->price_currency->value,
            'available_qty' => $this->available(),
        ];
    }
}
