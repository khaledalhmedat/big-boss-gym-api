<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\Product;
use App\Modules\Shop\Models\Variant;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "product": min_price / currency = the cheapest active variant;
 * in_stock = an active variant has something available.
 *
 * @mixin Product
 */
class ProductResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        $active = $this->variants->where('active', true);
        $cheapest = $active->sortBy(fn (Variant $v) => (float) $v->price)->first();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'image_url' => $this->imageUrl(),
            'category' => ['id' => $this->category->id, 'name' => $this->category->name],
            'active' => $this->active,
            'min_price' => $cheapest?->price,
            'currency' => $cheapest?->price_currency->value,
            'in_stock' => $active->contains(fn (Variant $v) => $v->available() > 0),
        ];
    }
}
