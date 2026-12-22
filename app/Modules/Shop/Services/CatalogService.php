<?php

namespace App\Modules\Shop\Services;

use App\Modules\Shop\Models\Product;
use App\Modules\Shop\Models\Variant;
use App\Modules\Shop\Repositories\CatalogRepository;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** F15 — products and their variants. Stock is never set here: only the stock ledger changes it. */
class CatalogService
{
    public function __construct(
        private readonly CatalogRepository $catalog,
        private readonly AuditLogger $audit,
    ) {}

    public function saveProduct(Product $product, array $data): Product
    {
        $isNew = ! $product->exists;
        $product = $this->catalog->saveProduct($product, [
            'category_id' => (int) $data['category_id'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
        ] + (array_key_exists('active', $data) ? ['active' => (bool) $data['active']] : []));

        $this->audit->log($isNew ? 'shop.product_created' : 'shop.product_updated', $product);

        return $product;
    }

    public function setImage(Product $product, UploadedFile $image): Product
    {
        $old = $product->image_path;
        $path = $image->storeAs("shop/products/{$product->id}", Str::uuid().'.'.$image->extension(), 'public');
        $product = $this->catalog->saveProduct($product, ['image_path' => $path]);

        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return $product;
    }

    /** Creates (new Variant) or updates a variant. 422 duplicate_sku when the SKU is used. */
    public function saveVariant(Variant $variant, array $data): Variant
    {
        if ($this->catalog->skuTaken($data['sku'], $variant->exists ? $variant->id : null)) {
            throw ApiException::forField(ErrorCode::DuplicateSku, 'sku');
        }

        try {
            return DB::transaction(function () use ($variant, $data) {
                $isNew = ! $variant->exists;
                $saved = $this->catalog->saveVariant($variant, [
                    'sku' => $data['sku'],
                    'size' => $data['size'] ?? null,
                    'weight' => $data['weight'] ?? null,
                    'flavor' => $data['flavor'] ?? null,
                    'color' => $data['color'] ?? null,
                    'price' => Money::of($data['price']),
                    'price_currency' => $data['price_currency'],
                ], array_values(array_unique($data['barcodes'] ?? [])));

                $this->audit->log($isNew ? 'shop.variant_created' : 'shop.variant_updated', $saved, ['sku' => $saved->sku]);

                return $saved;
            });
        } catch (UniqueConstraintViolationException) {
            // Two requests with the same SKU at the same moment.
            throw ApiException::forField(ErrorCode::DuplicateSku, 'sku');
        }
    }
}
