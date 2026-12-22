<?php

namespace Tests\Feature\Shop;

use App\Modules\Core\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Adds a customer and helpers for the store and order tests (F14 / F16). */
abstract class StoreTestCase extends ShopTestCase
{
    protected User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = User::factory()->customer()->create(['name' => 'Sara Customer']);
    }

    /** A request as $user (the customer by default), with a fresh Idempotency-Key. */
    protected function as(?User $user, string $method, string $uri, array $data = [], ?string $key = null): TestResponse
    {
        $user ??= $this->customer;

        return $this->actingWithToken($user)
            ->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())
            ->json($method, self::API.'/'.$uri, $data);
    }

    protected function guest(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->withoutToken()->json($method, self::API.'/'.$uri, $data);
    }

    protected function admin(string $method, string $uri, array $data = [], ?string $key = null): TestResponse
    {
        return $this->as($this->admin, $method, 'admin/orders'.$uri, $data, $key);
    }

    /** Places a pickup order for the customer and returns it. */
    protected function placeOrder(array $items, string $currency = 'USD', array $extra = []): array
    {
        return $this->as(null, 'POST', 'orders', $extra + [
            'items' => $items,
            'currency' => $currency,
            'delivery_method' => 'pickup',
            'payment_method' => 'cod',
        ])->assertCreated()->json('data');
    }
}
