<?php

namespace Tests\Feature\Shop;

use App\Modules\Core\Models\User;
use App\Modules\Shop\Models\Category;
use App\Modules\Shop\Models\Product;
use App\Modules\Shop\Models\Variant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;

/** F15 §17.1 — settings, categories, products, variants. */
class CatalogTest extends ShopTestCase
{
    #[Test]
    public function the_shop_is_admin_only(): void
    {
        foreach ([User::factory()->coach()->create(), User::factory()->player()->create(), User::factory()->create()] as $user) {
            $this->assertApiError($this->actingWithToken($user)->getJson(self::API.'/shop/products'), 403, 'forbidden');
            $this->assertApiError($this->actingWithToken($user)->getJson(self::API.'/shop/inventory'), 403, 'forbidden');
        }
    }

    #[Test]
    public function admin_reads_and_changes_the_settings(): void
    {
        $this->shop('GET', 'settings')->assertOk()->assertExactJson(['data' => ['shop_name' => 'Big Boss Shop', 'default_rate' => '13000.00']]);

        $this->shop('PUT', 'settings', ['shop_name' => 'BB Store', 'default_rate' => '14500'])
            ->assertOk()->assertExactJson(['data' => ['shop_name' => 'BB Store', 'default_rate' => '14500.00']]);

        $this->assertApiError($this->shop('PUT', 'settings', ['shop_name' => 'X', 'default_rate' => '0']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['default_rate']);
    }

    #[Test]
    public function categories_are_listed_without_pagination(): void
    {
        $id = $this->shop('POST', 'categories', ['name' => 'Supplements'])->assertCreated()->assertJsonPath('data.active', true)->json('data.id');
        $this->shop('PUT', "categories/{$id}", ['name' => 'Protein', 'active' => false])->assertOk()->assertJsonPath('data.name', 'Protein');

        $this->shop('GET', 'categories')->assertOk()->assertJsonMissingPath('meta')->assertJsonPath('data.0', ['id' => $id, 'name' => 'Protein', 'active' => false]);
    }

    #[Test]
    public function products_have_variants_min_price_and_stock_flag(): void
    {
        $category = Category::query()->create(['name' => 'Supplements']);

        $productId = $this->shop('POST', 'products', ['category_id' => $category->id, 'name' => 'Whey Protein', 'description' => 'Fast protein'])
            ->assertCreated()
            ->assertJsonPath('data.category', ['id' => $category->id, 'name' => 'Supplements'])
            ->assertJsonPath('data.min_price', null)
            ->assertJsonPath('data.in_stock', false)
            ->assertJsonPath('data.variants', [])
            ->json('data.id');

        $this->shop('POST', "products/{$productId}/variants", ['sku' => 'WHEY-2KG-CH', 'barcodes' => ['6291234567890'], 'weight' => '2 kg', 'flavor' => 'Chocolate', 'price' => '55', 'price_currency' => 'USD'])
            ->assertCreated()
            ->assertJsonPath('data.label', 'Whey Protein — 2 kg / Chocolate')
            ->assertJsonPath('data.barcodes', ['6291234567890'])
            ->assertJsonPath('data.price', '55.00')
            ->assertJsonPath('data.qty_sellable', 0)
            ->assertJsonPath('data.avg_cost_usd', '0.00');
        $cheap = $this->shop('POST', "products/{$productId}/variants", ['sku' => 'WHEY-1KG', 'weight' => '1 kg', 'price' => '30', 'price_currency' => 'USD'])->json('data');

        $this->stock(Variant::query()->find($cheap['id']), 5);

        $this->shop('GET', "products/{$productId}")
            ->assertOk()
            ->assertJsonPath('data.min_price', '30.00')
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.in_stock', true)
            ->assertJsonCount(2, 'data.variants');

        $this->shop('GET', 'products?q=whey&active=1')->assertJsonPath('meta.total', 1)->assertJsonMissingPath('data.0.variants');
        $this->shop('PUT', "products/{$productId}", ['category_id' => $category->id, 'name' => 'Whey Protein', 'active' => false])->assertJsonPath('data.active', false);
        $this->shop('GET', 'products?active=1')->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function a_product_image_is_uploaded(): void
    {
        Storage::fake('public');
        $product = Product::query()->create(['category_id' => Category::query()->create(['name' => 'C'])->id, 'name' => 'Shaker']);

        $url = $this->actingWithToken($this->admin)->post(self::API."/shop/products/{$product->id}/image", ['image' => UploadedFile::fake()->create('s.png', 100, 'image/png')])
            ->assertOk()->json('data.image_url');

        $this->assertNotNull($url);
        Storage::disk('public')->assertExists($product->refresh()->image_path);
    }

    #[Test]
    public function skus_and_barcodes_are_unique(): void
    {
        $existing = $this->variant(['sku' => 'WHEY-2KG']);
        $existing->barcodes()->create(['code' => '111']);
        $productId = $existing->product_id;

        $this->assertApiError($this->shop('POST', "products/{$productId}/variants", ['sku' => 'whey-2kg', 'price' => '1', 'price_currency' => 'USD']), 422, 'duplicate_sku')
            ->assertJsonValidationErrors(['sku']);

        $this->assertApiError($this->shop('POST', "products/{$productId}/variants", ['sku' => 'NEW', 'barcodes' => ['111'], 'price' => '1', 'price_currency' => 'EUR']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['barcodes.0', 'price_currency']);

        // Updating keeps its own SKU and barcode.
        $this->shop('PUT', "variants/{$existing->id}", ['sku' => 'WHEY-2KG', 'barcodes' => ['111', '222'], 'price' => '60', 'price_currency' => 'SYP'])
            ->assertOk()->assertJsonPath('data.barcodes', ['111', '222'])->assertJsonPath('data.price_currency', 'SYP');
    }

    #[Test]
    public function variants_are_found_by_search_and_barcode(): void
    {
        $variant = $this->variant(['sku' => 'CREA-300']);
        $variant->barcodes()->create(['code' => '6290000000001']);
        $this->variant(['sku' => 'BAR-01'], 'Protein Bar');

        $this->shop('GET', 'variants/search?q=whey')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('meta')
            ->assertJsonPath('data.0', ['id' => $variant->id, 'label' => 'Whey Protein — 2 kg / Chocolate', 'sku' => 'CREA-300', 'price' => '50.00', 'price_currency' => 'USD', 'qty_sellable' => 0]);
        $this->shop('GET', 'variants/search?q=BAR&limit=5')->assertJsonPath('data.0.sku', 'BAR-01');

        $this->shop('GET', 'variants/by-barcode/6290000000001')->assertOk()->assertJsonPath('data.id', $variant->id);
        $this->shop('GET', 'variants/by-barcode/0000')->assertNotFound();

        $this->shop('PATCH', "variants/{$variant->id}/active", ['active' => false])->assertOk()->assertJsonPath('data.active', false);
    }
}
