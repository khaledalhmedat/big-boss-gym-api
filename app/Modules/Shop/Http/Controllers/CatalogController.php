<?php

namespace App\Modules\Shop\Http\Controllers;

use App\Modules\Shop\Http\Requests\ListProductsRequest;
use App\Modules\Shop\Http\Requests\ProductImageRequest;
use App\Modules\Shop\Http\Requests\SaveCategoryRequest;
use App\Modules\Shop\Http\Requests\SaveProductRequest;
use App\Modules\Shop\Http\Requests\SaveSettingsRequest;
use App\Modules\Shop\Http\Requests\SaveVariantRequest;
use App\Modules\Shop\Http\Requests\SearchVariantsRequest;
use App\Modules\Shop\Http\Resources\CategoryResource;
use App\Modules\Shop\Http\Resources\ProductDetailResource;
use App\Modules\Shop\Http\Resources\ProductResource;
use App\Modules\Shop\Http\Resources\VariantResource;
use App\Modules\Shop\Http\Resources\VariantShortResource;
use App\Modules\Shop\Models\Category;
use App\Modules\Shop\Models\Product;
use App\Modules\Shop\Models\ShopSetting;
use App\Modules\Shop\Models\Variant;
use App\Modules\Shop\Repositories\CatalogRepository;
use App\Modules\Shop\Services\CatalogService;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use App\Support\Http\Requests\ActiveRequest;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F15 §17.1 — settings, categories, products and variants (admin). */
class CatalogController
{
    public function __construct(
        private readonly CatalogService $service,
        private readonly CatalogRepository $catalog,
        private readonly AuditLogger $audit,
    ) {}

    // ---- Settings -----------------------------------------------------------

    public function settings(): JsonResponse
    {
        return $this->settingsResponse(ShopSetting::current());
    }

    public function updateSettings(SaveSettingsRequest $request): JsonResponse
    {
        $settings = ShopSetting::current();
        $settings->update(['shop_name' => $request->validated('shop_name'), 'default_rate' => Money::of($request->validated('default_rate'))]);
        $this->audit->log('shop.settings_updated', $settings, ['default_rate' => $settings->default_rate]);

        return $this->settingsResponse($settings);
    }

    private function settingsResponse(ShopSetting $settings): JsonResponse
    {
        return response()->json(['data' => ['shop_name' => $settings->shop_name, 'default_rate' => $settings->default_rate]]);
    }

    // ---- Categories (not paginated) -----------------------------------------

    public function categories(): AnonymousResourceCollection
    {
        return CategoryResource::collection($this->catalog->categories());
    }

    public function storeCategory(SaveCategoryRequest $request): JsonResponse
    {
        $category = $this->catalog->saveCategory(new Category, $request->validated() + ['active' => true]);

        return (new CategoryResource($category))->response()->setStatusCode(201);
    }

    public function updateCategory(SaveCategoryRequest $request, int $category): CategoryResource
    {
        return new CategoryResource($this->catalog->saveCategory($this->catalog->findCategoryOrFail($category), $request->validated()));
    }

    // ---- Products -----------------------------------------------------------

    public function products(ListProductsRequest $request): AnonymousResourceCollection
    {
        return ProductResource::collection($this->catalog->products($request->validated(), $request->perPage(), $request->page()));
    }

    public function storeProduct(SaveProductRequest $request): JsonResponse
    {
        return (new ProductDetailResource($this->service->saveProduct(new Product, $request->validated())))->response()->setStatusCode(201);
    }

    public function showProduct(int $product): ProductDetailResource
    {
        return new ProductDetailResource($this->catalog->findProductOrFail($product));
    }

    public function updateProduct(SaveProductRequest $request, int $product): ProductDetailResource
    {
        return new ProductDetailResource($this->service->saveProduct($this->catalog->findProductOrFail($product), $request->validated()));
    }

    public function productImage(ProductImageRequest $request, int $product): ProductDetailResource
    {
        return new ProductDetailResource($this->service->setImage($this->catalog->findProductOrFail($product), $request->file('image')));
    }

    // ---- Variants -----------------------------------------------------------

    public function storeVariant(SaveVariantRequest $request, int $product): JsonResponse
    {
        $variant = new Variant(['product_id' => $this->catalog->findProductOrFail($product)->id]);

        return (new VariantResource($this->service->saveVariant($variant, $request->validated())))->response()->setStatusCode(201);
    }

    public function updateVariant(SaveVariantRequest $request, int $variant): VariantResource
    {
        return new VariantResource($this->service->saveVariant($this->catalog->findVariantOrFail($variant), $request->validated()));
    }

    public function setVariantActive(ActiveRequest $request, int $variant): VariantResource
    {
        $found = $this->catalog->findVariantOrFail($variant);
        $found->update(['active' => $request->boolean('active')]);

        return new VariantResource($found);
    }

    /** { data: [{ id, label, sku, price, price_currency, qty_sellable }] } — not paginated. */
    public function searchVariants(SearchVariantsRequest $request): AnonymousResourceCollection
    {
        return VariantShortResource::collection($this->catalog->searchVariants(
            $request->validated('q'),
            (int) ($request->validated('limit') ?? 20),
        ));
    }

    /** By barcode (or SKU). 404 when nothing matches — the app relies on that. */
    public function byBarcode(string $code): VariantShortResource
    {
        $variant = $this->catalog->findByBarcodeOrSku($code) ?? throw ApiException::of(ErrorCode::NotFound);

        return new VariantShortResource($variant);
    }
}
