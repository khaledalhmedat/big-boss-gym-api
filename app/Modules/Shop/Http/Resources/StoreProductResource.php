<?php

namespace App\Modules\Shop\Http\Resources;

use Illuminate\Http\Request;

/** GET /store/products/{id}: the product with its active variants (customer fields). */
class StoreProductResource extends ProductResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + ['variants' => StoreVariantResource::collection($this->variants)];
    }
}
