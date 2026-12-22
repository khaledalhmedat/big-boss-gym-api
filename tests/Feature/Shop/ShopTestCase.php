<?php

namespace Tests\Feature\Shop;

use App\Modules\Core\Models\User;
use App\Modules\Shop\Models\Category;
use App\Modules\Shop\Models\Product;
use App\Modules\Shop\Models\Supplier;
use App\Modules\Shop\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Shared setup for the shop tests: an admin and helpers to build catalog and stock. */
abstract class ShopTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    /** A request as the admin, with a fresh Idempotency-Key. */
    protected function shop(string $method, string $uri, array $data = [], ?string $key = null): TestResponse
    {
        return $this->actingWithToken($this->admin)
            ->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())
            ->json($method, self::API.'/shop/'.$uri, $data);
    }

    protected function variant(array $attributes = [], string $product = 'Whey Protein'): Variant
    {
        $category = Category::query()->firstOrCreate(['name' => 'Supplements']);
        $productModel = Product::query()->firstOrCreate(['name' => $product], ['category_id' => $category->id]);

        return Variant::query()->create($attributes + [
            'product_id' => $productModel->id,
            'sku' => 'SKU-'.Str::upper(Str::random(6)),
            'weight' => '2 kg',
            'flavor' => 'Chocolate',
            'price' => '50.00',
            'price_currency' => 'USD',
        ]);
    }

    protected function supplier(string $name = 'Nutri Co'): Supplier
    {
        return Supplier::query()->create(['name' => $name]);
    }

    /** Buys and receives stock through the API, so it goes through the ledger. */
    protected function stock(Variant $variant, int $qty, string $unitCost = '20.00', string $currency = 'USD', string $rate = '13000'): void
    {
        $purchase = $this->shop('POST', 'purchases', [
            'supplier_id' => $this->supplier('Stock supplier '.Str::random(4))->id,
            'date' => '2026-12-01',
            'currency' => $currency,
            'rate' => $rate,
            'lines' => [['variant_id' => $variant->id, 'qty' => $qty, 'unit_cost' => $unitCost]],
        ])->assertCreated()->json('data');

        $this->shop('POST', "purchases/{$purchase['id']}/receive", [
            'date' => '2026-12-01',
            'lines' => [['purchase_line_id' => $purchase['lines'][0]['id'], 'qty' => $qty]],
        ])->assertCreated();
    }
}
