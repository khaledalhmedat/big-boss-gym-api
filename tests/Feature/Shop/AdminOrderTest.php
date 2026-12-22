<?php

namespace Tests\Feature\Shop;

use App\Modules\Core\Models\User;
use App\Modules\Shop\Models\Variant;
use PHPUnit\Framework\Attributes\Test;

/** F16 — the admin processes orders: confirm (reserve) → ready → deliver (sale), or cancel. */
class AdminOrderTest extends StoreTestCase
{
    private Variant $whey;

    private Variant $shaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->whey = $this->variant(['sku' => 'WHEY', 'price' => '50.00']);
        $this->shaker = $this->variant(['sku' => 'SHAKER', 'price' => '5.00'], product: 'Shaker');
        $this->stock($this->whey, 5, '20.00');
        $this->stock($this->shaker, 10, '1.00');
    }

    private function order(int $wheyQty = 2, int $shakerQty = 1, string $currency = 'USD'): array
    {
        return $this->placeOrder([
            ['variant_id' => $this->whey->id, 'qty' => $wheyQty],
            ['variant_id' => $this->shaker->id, 'qty' => $shakerQty],
        ], $currency);
    }

    #[Test]
    public function the_full_cycle_reserves_then_sells_the_stock(): void
    {
        $order = $this->order(2, 1);

        // Confirm → reserved, sellable untouched; the counter cannot sell reserved units.
        $this->admin('POST', "/{$order['id']}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->assertSame([5, 2], [$this->whey->refresh()->qty_sellable, $this->whey->qty_reserved]);
        $this->assertDatabaseHas('stock_movements', ['variant_id' => $this->whey->id, 'type' => 'order_reserve', 'bucket' => 'reserved', 'qty' => 2, 'doc_no' => $order['no']]);
        $this->assertApiError($this->shop('POST', 'sales', [
            'currency' => 'USD', 'method' => 'cash', 'lines' => [['variant_id' => $this->whey->id, 'qty' => 4, 'unit_price' => '50']],
        ]), 422, 'insufficient_stock');

        $this->admin('POST', "/{$order['id']}/ready")->assertOk()->assertJsonPath('data.status', 'ready');

        // Deliver → one sale in the order's currency and prices; reservation released, stock taken.
        $delivered = $this->admin('POST', "/{$order['id']}/deliver", ['method' => 'cash'], 'deliver-1')->assertOk();
        $delivered->assertJsonPath('data.status', 'delivered');
        $saleId = $delivered->json('data.sale_id');
        $this->assertNotNull($saleId);

        $sale = $this->shop('GET', "sales/{$saleId}")->assertOk()->json('data');
        $this->assertSame($order['id'], $sale['order_id']);
        $this->assertSame('105.00', $sale['total']);
        $this->assertSame('cash', $sale['method']);
        $this->assertSame(['50.00', '5.00'], array_column($sale['lines'], 'unit_price'));

        $this->assertSame([3, 0], [$this->whey->refresh()->qty_sellable, $this->whey->qty_reserved]);
        $this->assertSame([9, 0], [$this->shaker->refresh()->qty_sellable, $this->shaker->qty_reserved]);
        $this->assertDatabaseHas('stock_movements', ['variant_id' => $this->whey->id, 'type' => 'order_release', 'qty' => -2]);
        $this->assertDatabaseHas('stock_movements', ['variant_id' => $this->whey->id, 'type' => 'sale', 'qty' => -2]);

        // Same key again → the same order, no second sale.
        $this->admin('POST', "/{$order['id']}/deliver", ['method' => 'cash'], 'deliver-1')->assertOk()->assertJsonPath('data.sale_id', $saleId);
        $this->assertDatabaseCount('sales', 1);

        // History and notifications to the owner.
        $detail = $this->admin('GET', "/{$order['id']}")->assertOk()->json('data');
        $this->assertSame(['pending', 'confirmed', 'ready', 'delivered'], array_column($detail['history'], 'status'));
        $this->assertSame(['id' => $this->customer->id, 'name' => 'Sara Customer', 'phone' => $this->customer->phone], $detail['customer']);
        $this->assertSame(3, $this->customer->notifications()->where('type', 'order_status')->count());
        $this->assertDatabaseHas('notifications', ['user_id' => $this->customer->id, 'type' => 'order_status', 'data->status' => 'delivered']);
    }

    #[Test]
    public function confirming_without_enough_stock_changes_nothing(): void
    {
        $first = $this->order(4, 1);
        $second = $this->order(2, 1); // both fit at checkout (5 in stock), but not together

        $this->admin('POST', "/{$first['id']}/confirm")->assertOk();
        $this->assertApiError($this->admin('POST', "/{$second['id']}/confirm"), 422, 'insufficient_stock')
            ->assertJsonValidationErrors('lines.0.qty');

        $this->admin('GET', "/{$second['id']}")->assertJsonPath('data.status', 'pending');
        $this->assertSame(4, $this->whey->refresh()->qty_reserved);
        $this->assertSame(1, $this->shaker->refresh()->qty_reserved); // the shaker line of #2 was rolled back too
    }

    #[Test]
    public function cancelling_releases_the_reservation_and_needs_a_reason(): void
    {
        $order = $this->order(2, 3);
        $this->admin('POST', "/{$order['id']}/confirm")->assertOk();

        $this->assertApiError($this->admin('POST', "/{$order['id']}/cancel", ['reason' => 'no']), 422, 'reason_required');

        $this->admin('POST', "/{$order['id']}/cancel", ['reason' => 'Customer unreachable'])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancel_reason', 'Customer unreachable')
            ->assertJsonPath('data.history.2.note', 'Customer unreachable');

        $this->assertSame([5, 0], [$this->whey->refresh()->qty_sellable, $this->whey->qty_reserved]);
        $this->assertSame(0, $this->shaker->refresh()->qty_reserved);
        $this->assertDatabaseHas('stock_movements', ['variant_id' => $this->shaker->id, 'type' => 'order_release', 'qty' => -3, 'note' => 'Customer unreachable']);

        // A pending order cancels without stock movements.
        $pending = $this->order(1, 1);
        $this->admin('POST', "/{$pending['id']}/cancel", ['reason' => 'Duplicate order'])->assertOk();
        $this->assertDatabaseCount('stock_movements', 2 + 2 + 2); // 2 receipts, 2 reserves, 2 releases
    }

    #[Test]
    public function steps_out_of_order_are_conflicts(): void
    {
        $order = $this->order();

        $this->assertApiError($this->admin('POST', "/{$order['id']}/ready"), 409, 'conflict');
        $this->assertApiError($this->admin('POST', "/{$order['id']}/deliver", ['method' => 'cash']), 409, 'conflict');

        $this->admin('POST', "/{$order['id']}/confirm")->assertOk();
        $this->assertApiError($this->admin('POST', "/{$order['id']}/confirm"), 409, 'conflict');

        $this->admin('POST', "/{$order['id']}/cancel", ['reason' => 'Out of town'])->assertOk();
        $this->assertApiError($this->admin('POST', "/{$order['id']}/cancel", ['reason' => 'Again please']), 409, 'conflict');
        $this->assertApiError($this->admin('POST', "/{$order['id']}/confirm"), 409, 'conflict');
    }

    #[Test]
    public function deliver_in_syp_keeps_the_order_rate_and_needs_a_method(): void
    {
        $order = $this->order(1, 0 + 1, 'SYP');
        $this->shop('PUT', 'settings', ['shop_name' => 'Big Boss Shop', 'default_rate' => '15000'])->assertOk(); // rate changes later

        $this->admin('POST', "/{$order['id']}/confirm")->assertOk();
        $this->admin('POST', "/{$order['id']}/ready")->assertOk();
        $this->assertApiError($this->admin('POST', "/{$order['id']}/deliver", ['method' => 'bitcoin']), 422, 'validation_failed');

        $saleId = $this->admin('POST', "/{$order['id']}/deliver", ['method' => 'card'])->json('data.sale_id');
        $sale = $this->shop('GET', "sales/{$saleId}")->json('data');

        $this->assertSame(['SYP', '13000.00', '715000.00', 'card'], [$sale['currency'], $sale['rate'], $sale['total'], $sale['method']]);
    }

    #[Test]
    public function the_admin_list_filters_and_shows_the_customer(): void
    {
        $a = $this->order();
        $other = User::factory()->customer()->create(['name' => 'Omar Buyer']);
        $b = $this->as($other, 'POST', 'orders', [
            'items' => [['variant_id' => $this->shaker->id, 'qty' => 1]], 'currency' => 'USD', 'delivery_method' => 'pickup', 'payment_method' => 'cod',
        ])->json('data');
        $this->admin('POST', "/{$a['id']}/confirm")->assertOk();

        $list = $this->admin('GET', '')->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertSame([$b['id'], $a['id']], array_column($list->json('data'), 'id')); // newest first
        $this->assertSame('Omar Buyer', $list->json('data.0.customer.name'));
        $this->assertArrayNotHasKey('lines', $list->json('data.0'));

        $this->admin('GET', '?status=confirmed')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a['id']);
        $this->admin('GET', '?q=omar')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $b['id']);
        $this->admin('GET', '?q='.$a['no'])->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a['id']);
        $this->admin('GET', '?from='.now()->addDay()->toDateString())->assertJsonCount(0, 'data');

        $this->as(null, 'GET', 'admin/orders')->assertForbidden();
        $this->as(User::factory()->coach()->create(), 'POST', "admin/orders/{$a['id']}/ready")->assertForbidden();
    }
}
