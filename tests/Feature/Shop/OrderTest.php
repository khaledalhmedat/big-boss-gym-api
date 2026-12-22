<?php

namespace Tests\Feature\Shop;

use App\Modules\Core\Models\User;
use App\Modules\Shop\Models\Variant;
use PHPUnit\Framework\Attributes\Test;

/** F14 — placing, viewing and cancelling one's own orders. */
class OrderTest extends StoreTestCase
{
    private Variant $whey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->whey = $this->variant(['sku' => 'WHEY', 'price' => '50.00']);
        $this->stock($this->whey, 5);
    }

    #[Test]
    public function an_order_freezes_prices_and_does_not_reserve_stock(): void
    {
        $order = $this->placeOrder([['variant_id' => $this->whey->id, 'qty' => 2]], 'SYP', ['note' => 'After 6pm please']);

        $this->assertMatchesRegularExpression('/^ORD-\d{6}$/', $order['no']);
        $this->assertSame('pending', $order['status']);
        $this->assertSame('pickup', $order['delivery_method']);
        $this->assertSame('cod', $order['payment_method']);
        $this->assertNull($order['address']);
        $this->assertSame('SYP', $order['currency']);
        $this->assertSame('13000.00', $order['rate']);
        $this->assertSame('1300000.00', $order['total']);
        $this->assertSame('650000.00', $order['lines'][0]['unit_price']);
        $this->assertSame('1300000.00', $order['lines'][0]['line_total']);
        $this->assertSame(['id', 'label', 'sku', 'image_url'], array_keys($order['lines'][0]['variant']));
        $this->assertSame([['status' => 'pending', 'note' => null, 'created_at' => $order['history'][0]['created_at']]], $order['history']);

        // A price change later does not touch the order; stock is not reserved yet.
        $this->whey->update(['price' => '99.00']);
        $this->as(null, 'GET', "orders/{$order['id']}")->assertOk()->assertJsonPath('data.total', '1300000.00');
        $this->assertSame(0, $this->whey->refresh()->qty_reserved);

        // The admins are told.
        $this->assertDatabaseHas('notifications', ['user_id' => $this->admin->id, 'type' => 'order_created']);
    }

    #[Test]
    public function delivery_needs_an_own_address_and_keeps_a_copy_of_it(): void
    {
        $address = $this->as(null, 'POST', 'addresses', ['label' => 'Home', 'city' => 'Damascus', 'address_line' => 'Mazzeh', 'phone' => '0933123456'])
            ->json('data');
        $theirs = $this->as(User::factory()->customer()->create(), 'POST', 'addresses', ['city' => 'Homs', 'address_line' => 'X', 'phone' => '0933123457'])
            ->json('data');

        $body = ['items' => [['variant_id' => $this->whey->id, 'qty' => 1]], 'currency' => 'USD', 'delivery_method' => 'delivery', 'payment_method' => 'cod'];

        $this->assertApiError($this->as(null, 'POST', 'orders', $body), 422, 'validation_failed')->assertJsonValidationErrors('address_id');
        $this->assertApiError($this->as(null, 'POST', 'orders', $body + ['address_id' => $theirs['id']]), 422, 'validation_failed')
            ->assertJsonValidationErrors('address_id');
        $this->assertApiError($this->as(null, 'POST', 'orders', ['payment_method' => 'card'] + $body + ['address_id' => $address['id']]), 422, 'validation_failed')
            ->assertJsonValidationErrors('payment_method');

        $order = $this->as(null, 'POST', 'orders', $body + ['address_id' => $address['id']])->assertCreated()->json('data');
        $this->assertSame(['label' => 'Home', 'city' => 'Damascus', 'address_line' => 'Mazzeh', 'phone' => $address['phone']], $order['address']);

        $this->as(null, 'DELETE', "addresses/{$address['id']}")->assertNoContent();
        $this->as(null, 'GET', "orders/{$order['id']}")->assertJsonPath('data.address.city', 'Damascus');
    }

    #[Test]
    public function ordering_more_than_available_or_an_inactive_item_is_refused(): void
    {
        $this->whey->forceFill(['qty_reserved' => 4])->save();

        $this->assertApiError($this->as(null, 'POST', 'orders', [
            'items' => [['variant_id' => $this->whey->id, 'qty' => 2]], 'currency' => 'USD', 'delivery_method' => 'pickup', 'payment_method' => 'cod',
        ]), 422, 'insufficient_stock')->assertJsonValidationErrors('items.0.qty');

        $off = $this->variant(['sku' => 'OFF', 'active' => false]);
        $this->assertApiError($this->as(null, 'POST', 'orders', [
            'items' => [['variant_id' => $off->id, 'qty' => 1]], 'currency' => 'USD', 'delivery_method' => 'pickup', 'payment_method' => 'cod',
        ]), 422, 'validation_failed')->assertJsonValidationErrors('items.0.variant_id');

        $this->assertDatabaseCount('orders', 0);
    }

    #[Test]
    public function the_same_idempotency_key_places_one_order(): void
    {
        $body = ['items' => [['variant_id' => $this->whey->id, 'qty' => 1]], 'currency' => 'USD', 'delivery_method' => 'pickup', 'payment_method' => 'cod'];

        $first = $this->as(null, 'POST', 'orders', $body, 'key-1')->assertCreated();
        $again = $this->as(null, 'POST', 'orders', $body, 'key-1')->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $again->json('data.id'));
        $this->assertDatabaseCount('orders', 1);
        $this->assertApiError($this->flushHeaders()->actingWithToken($this->customer)->postJson(self::API.'/orders', $body), 422, 'idempotency_key_required');
    }

    #[Test]
    public function customers_see_only_their_own_orders(): void
    {
        $mine = $this->placeOrder([['variant_id' => $this->whey->id, 'qty' => 1]]);
        $other = User::factory()->player()->create();
        $theirs = $this->as($other, 'POST', 'orders', [
            'items' => [['variant_id' => $this->whey->id, 'qty' => 1]], 'currency' => 'USD', 'delivery_method' => 'pickup', 'payment_method' => 'cod',
        ])->assertCreated()->json('data'); // any signed-in user can order

        $list = $this->as(null, 'GET', 'orders')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
        $this->assertSame($mine['id'], $list->json('data.0.id'));
        $this->assertArrayNotHasKey('lines', $list->json('data.0'));
        $this->assertArrayNotHasKey('history', $list->json('data.0'));

        $this->as(null, 'GET', "orders/{$theirs['id']}")->assertNotFound();
        $this->as(null, 'POST', "orders/{$theirs['id']}/cancel")->assertNotFound();
        $this->as(null, 'GET', 'orders?status=cancelled')->assertJsonCount(0, 'data');
        $this->guest('GET', 'orders')->assertUnauthorized();
    }

    #[Test]
    public function the_owner_can_cancel_only_a_pending_order(): void
    {
        $order = $this->placeOrder([['variant_id' => $this->whey->id, 'qty' => 1]]);

        $this->as(null, 'POST', "orders/{$order['id']}/cancel")->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.history.1.status', 'cancelled');
        $this->assertApiError($this->as(null, 'POST', "orders/{$order['id']}/cancel"), 409, 'conflict');

        $confirmed = $this->placeOrder([['variant_id' => $this->whey->id, 'qty' => 1]]);
        $this->admin('POST', "/{$confirmed['id']}/confirm")->assertOk();
        $this->assertApiError($this->as(null, 'POST', "orders/{$confirmed['id']}/cancel"), 409, 'conflict');
    }
}
