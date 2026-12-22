<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\Variant;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The short variant used by search and barcode lookup.
 *
 * @mixin Variant
 */
class VariantShortResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label(),
            'sku' => $this->sku,
            'price' => $this->price,
            'price_currency' => $this->price_currency->value,
            'qty_sellable' => $this->qty_sellable,
        ];
    }
}
