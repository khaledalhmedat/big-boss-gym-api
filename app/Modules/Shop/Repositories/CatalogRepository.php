<?php

namespace App\Modules\Shop\Repositories;

use App\Modules\Shop\Models\Category;
use App\Modules\Shop\Models\Product;
use App\Modules\Shop\Models\Variant;
use App\Modules\Shop\Models\VariantBarcode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Categories, products and variants. */
class CatalogRepository
{
    public const VARIANT_WITH = ['product:id,name', 'barcodes:id,variant_id,code'];

    // ---- Categories ---------------------------------------------------------

    public function categories(): Collection
    {
        return Category::query()->orderByDesc('active')->orderBy('name')->get();
    }

    public function findCategoryOrFail(int $id): Category
    {
        return Category::query()->findOrFail($id);
    }

    public function saveCategory(Category $category, array $data): Category
    {
        $category->fill($data)->save();

        return $category;
    }

    // ---- Products -----------------------------------------------------------

    /** @param  array{q?: ?string, category_id?: ?int, active?: ?string}  $filters */
    public function products(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return Product::query()
            ->with(['category:id,name', 'variants'])
            ->when($filters['q'] ?? null, fn (Builder $q, string $search) => $q->where('name', 'like', "%{$search}%"))
            ->when($filters['category_id'] ?? null, fn (Builder $q, $id) => $q->where('category_id', $id))
            ->when(isset($filters['active']), fn (Builder $q) => $q->where('active', (bool) $filters['active']))
            ->orderBy('name')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findProductOrFail(int $id): Product
    {
        return Product::query()->with(['category:id,name', 'variants.barcodes', 'variants.product:id,name'])->findOrFail($id);
    }

    public function saveProduct(Product $product, array $data): Product
    {
        $product->fill($data)->save();

        return $this->findProductOrFail($product->id);
    }

    // ---- Variants -----------------------------------------------------------

    public function findVariantOrFail(int $id): Variant
    {
        return Variant::query()->with(self::VARIANT_WITH)->findOrFail($id);
    }

    public function skuTaken(string $sku, ?int $exceptId = null): bool
    {
        return Variant::query()
            ->whereRaw('LOWER(sku) = ?', [mb_strtolower($sku)])
            ->when($exceptId, fn (Builder $q, int $id) => $q->whereKeyNot($id))
            ->exists();
    }

    /** @param  list<string>  $barcodes */
    public function saveVariant(Variant $variant, array $data, array $barcodes): Variant
    {
        $variant->fill($data)->save();

        $variant->barcodes()->delete();
        foreach ($barcodes as $code) {
            VariantBarcode::query()->create(['variant_id' => $variant->id, 'code' => $code]);
        }

        return $this->findVariantOrFail($variant->id);
    }

    /** By name or SKU, active variants first, for the cashier's search box. */
    public function searchVariants(string $search, int $limit): Collection
    {
        return Variant::query()
            ->with('product:id,name')
            ->where(fn (Builder $q) => $q
                ->where('sku', 'like', "%{$search}%")
                ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', "%{$search}%")))
            ->orderByDesc('active')
            ->orderBy('sku')
            ->limit($limit)
            ->get();
    }

    // ---- Customer store (F14): active items only ------------------------------

    public function storeCategories(): Collection
    {
        return Category::query()->where('active', true)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Active products in active categories that have at least one active variant.
     *
     * @param  array{q?: ?string, category_id?: ?int, in_stock?: ?string}  $filters
     */
    public function storeProducts(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->storeQuery()
            ->when($filters['q'] ?? null, fn (Builder $q, string $search) => $q->where('name', 'like', "%{$search}%"))
            ->when($filters['category_id'] ?? null, fn (Builder $q, $id) => $q->where('category_id', $id))
            ->when(! empty($filters['in_stock']), fn (Builder $q) => $q->whereHas('variants', fn (Builder $v) => $v
                ->where('active', true)
                ->whereColumn('qty_sellable', '>', 'qty_reserved')))
            ->orderBy('name')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findStoreProductOrFail(int $id): Product
    {
        return $this->storeQuery()->findOrFail($id);
    }

    private function storeQuery(): Builder
    {
        $activeVariants = fn ($q) => $q->where('active', true);

        return Product::query()
            ->with(['category:id,name', 'variants' => $activeVariants, 'variants.product:id,name'])
            ->where('active', true)
            ->whereHas('category', fn (Builder $c) => $c->where('active', true))
            ->whereHas('variants', $activeVariants);
    }

    /** @param  list<int>  $ids */
    public function variantsForStore(array $ids): \Illuminate\Support\Collection
    {
        return Variant::query()->with('product:id,name,active,category_id', 'product.category:id,active')->whereIn('id', $ids)->get()->keyBy('id');
    }

    public function findByBarcodeOrSku(string $code): ?Variant
    {
        return Variant::query()
            ->with('product:id,name')
            ->where(fn (Builder $q) => $q
                ->whereHas('barcodes', fn (Builder $b) => $b->where('code', $code))
                ->orWhere('sku', $code))
            ->first();
    }
}
