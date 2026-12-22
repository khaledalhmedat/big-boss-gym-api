<?php

namespace App\Modules\Shop\Http\Controllers;

use App\Modules\Shop\Http\Requests\StoreProductsRequest;
use App\Modules\Shop\Http\Requests\ValidateCartRequest;
use App\Modules\Shop\Http\Resources\ProductResource;
use App\Modules\Shop\Http\Resources\StoreProductResource;
use App\Modules\Shop\Repositories\CatalogRepository;
use App\Modules\Shop\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F14 — the public store: anyone can browse and check a cart, no login needed. */
class StoreController
{
    public function __construct(
        private readonly CatalogRepository $catalog,
        private readonly CartService $cart,
    ) {}

    public function categories(): JsonResponse
    {
        return response()->json(['data' => $this->catalog->storeCategories()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])]);
    }

    public function products(StoreProductsRequest $request): AnonymousResourceCollection
    {
        return ProductResource::collection($this->catalog->storeProducts($request->validated(), $request->perPage(), $request->page()));
    }

    public function product(int $product): StoreProductResource
    {
        return new StoreProductResource($this->catalog->findStoreProductOrFail($product));
    }

    public function validateCart(ValidateCartRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->cart->validate($request->validated('items'), $request->validated('currency'))]);
    }
}
