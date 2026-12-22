<?php

namespace App\Modules\Shop\Http\Resources;

use Illuminate\Http\Request;

/** A product with all its variants (admin fields): GET /shop/products/{id} and the write endpoints. */
class ProductDetailResource extends ProductResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + ['variants' => VariantResource::collection($this->variants)];
    }
}
