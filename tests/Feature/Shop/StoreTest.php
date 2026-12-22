<?php

namespace Tests\Feature\Shop;

use App\Modules\Shop\Models\Category;
use App\Modules\Shop\Models\Product;
use PHPUnit\Framework\Attributes\Test;

/** F14 — the public catalog and the cart check. */
class StoreTest extends StoreTestCase
{
    #[Test]
    public function guests_see_only_active_items_without_costs(): void
    {
        $whey = $this->variant(['sku' => 'WHEY-CHOC', 'price' => '50.00']);
        $this->variant(['sku' => 'WHEY-VAN', 'flavor' => 'Vanilla', 'price' => '45.00', 'active' => false]);
        $this->stock($whey, 5, '20.00');
        $whey->forceFill(['qty_reserved' => 2])->save();

        $hidden = $this->variant(['sku' => 'OLD'], product: 'Old product');
        $hidden->product->update(['active' => false]);
        $closed = Category::query()->create(['name' => 'Closed', 'active' => false]);
        $this->variant(['sku' => 'CLOSED'], product: 'In closed category')->product->update(['category_id' => $closed->id]);

        $this->guest('GET', 'store/categories')->assertOk()->assertExactJson(['data' => [['id' => $whey->product->category_id, 'name' => 'Supplements']]]);

        $list = $this->guest('GET', 'store/products')->assertOk();
        $list->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Whey Protein')
            ->assertJsonPath('data.0.min_price', '50.00') // the inactive 45.00 variant does not count
            ->assertJsonPath('data.0.currency', 'USD')
            ->assertJsonPath('data.0.in_stock', true)
            ->assertJsonPath('meta.total', 1);

        $product = $this->guest('GET', "store/products/{$whey->product_id}")->assertOk();
        $product->assertJsonCount(1, 'data.variants')
            ->assertJsonPath('data.variants.0.available_qty', 3);
        $this->assertSame(
            ['id', 'product_id', 'sku', 'size', 'weight', 'flavor', 'color', 'price', 'price_currency', 'available_qty'],
            array_keys($product->json('data.variants.0')),
        );

        $this->guest('GET', "store/products/{$hidden->product_id}")->assertNotFound();
    }

    #[Test]
    public function the_in_stock_filter_keeps_products_that_can_be_bought(): void
    {
        $inStock = $this->variant(['sku' => 'A'], product: 'Creatine');
        $this->stock($inStock, 2);
        $allReserved = $this->variant(['sku' => 'B'], product: 'BCAA');
        $this->stock($allReserved, 2);
        $allReserved->forceFill(['qty_reserved' => 2])->save();
        $this->variant(['sku' => 'C'], product: 'Gloves');

        $this->guest('GET', 'store/products')->assertJsonPath('meta.total', 3);
        $this->guest('GET', 'store/products?in_stock=1')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Creatine');
        $this->guest('GET', 'store/products?q=bca')->assertJsonPath('data.0.name', 'BCAA')->assertJsonPath('data.0.in_stock', false);
    }

    #[Test]
    public function the_cart_is_priced_in_the_chosen_currency(): void
    {
        $whey = $this->variant(['sku' => 'WHEY', 'price' => '50.00']);       // USD
        $shaker = $this->variant(['sku' => 'SHAKER', 'price' => '65000.00', 'price_currency' => 'SYP'], product: 'Shaker');
        $off = $this->variant(['sku' => 'OFF', 'active' => false], product: 'Belt');
        $this->stock($whey, 4);
        $this->stock($shaker, 10);

        $cart = $this->guest('POST', 'store/cart/validate', [
            'currency' => 'SYP',
            'items' => [
                ['variant_id' => $whey->id, 'qty' => 2],
                ['variant_id' => $shaker->id, 'qty' => 3],
                ['variant_id' => $off->id, 'qty' => 1],
            ],
        ])->assertOk()->json('data');

        $this->assertSame('SYP', $cart['currency']);
        $this->assertSame('650000.00', $cart['lines'][0]['unit_price']); // 50 USD × 13000
        $this->assertTrue($cart['lines'][0]['ok']);
        $this->assertSame(['id' => $shaker->id, 'label' => 'Shaker — 2 kg / Chocolate', 'sku' => 'SHAKER'], $cart['lines'][1]['variant']);
        $this->assertFalse($cart['lines'][2]['ok']); // inactive
        $this->assertSame(0, $cart['lines'][2]['available_qty']);
        $this->assertSame('1495000.00', $cart['total']); // 2×650000 + 3×65000; the bad line is left out

        // In USD: 65000 SYP / 13000 = 5.00; asking for more than available → ok=false.
        $usd = $this->as(null, 'POST', 'store/cart/validate', [
            'currency' => 'USD',
            'items' => [['variant_id' => $shaker->id, 'qty' => 11], ['variant_id' => $whey->id, 'qty' => 0]],
        ])->assertOk()->json('data');
        $this->assertSame('5.00', $usd['lines'][0]['unit_price']);
        $this->assertSame(10, $usd['lines'][0]['available_qty']);
        $this->assertFalse($usd['lines'][0]['ok']);
        $this->assertFalse($usd['lines'][1]['ok']); // qty < 1
        $this->assertSame('0.00', $usd['total']);
    }

    #[Test]
    public function product_list_shape_matches_the_spec(): void
    {
        $this->variant(['sku' => 'X']);
        $row = $this->guest('GET', 'store/products')->json('data.0');

        $this->assertSame(['id', 'name', 'description', 'image_url', 'category', 'active', 'min_price', 'currency', 'in_stock'], array_keys($row));
        $this->assertSame(1, Product::query()->count());
    }
}
