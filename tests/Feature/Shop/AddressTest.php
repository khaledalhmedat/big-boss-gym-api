<?php

namespace Tests\Feature\Shop;

use App\Modules\Core\Models\User;
use PHPUnit\Framework\Attributes\Test;

/** F14 — the user's address book: one default address. */
class AddressTest extends StoreTestCase
{
    private function address(array $data = [], ?User $user = null): array
    {
        return $this->as($user, 'POST', 'addresses', $data + [
            'label' => 'Home', 'city' => 'Damascus', 'address_line' => 'Mazzeh, street 5', 'phone' => '0933123456',
        ])->assertCreated()->json('data');
    }

    #[Test]
    public function the_first_address_is_the_default_and_only_one_can_be(): void
    {
        $home = $this->address();
        $this->assertTrue($home['is_default']);

        $work = $this->address(['label' => 'Work']);
        $this->assertFalse($work['is_default']);

        $this->as(null, 'PUT', "addresses/{$work['id']}", [
            'label' => 'Work', 'city' => 'Damascus', 'address_line' => 'Abu Rummaneh', 'phone' => '0933123456', 'is_default' => true,
        ])->assertOk()->assertJsonPath('data.is_default', true)->assertJsonPath('data.address_line', 'Abu Rummaneh');

        $list = $this->as(null, 'GET', 'addresses')->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame([$work['id'], $home['id']], array_column($list->json('data'), 'id')); // default first
        $this->assertSame([true, false], array_column($list->json('data'), 'is_default'));
        $this->assertArrayNotHasKey('meta', $list->json());

        // Deleting the default passes it to the remaining address.
        $this->as(null, 'DELETE', "addresses/{$work['id']}")->assertNoContent();
        $this->as(null, 'GET', 'addresses')->assertJsonPath('data.0.id', $home['id'])->assertJsonPath('data.0.is_default', true);
    }

    #[Test]
    public function users_cannot_touch_each_others_addresses(): void
    {
        $other = User::factory()->player()->create();
        $theirs = $this->address(user: $other);

        $this->as(null, 'GET', 'addresses')->assertJsonCount(0, 'data');
        $this->as(null, 'DELETE', "addresses/{$theirs['id']}")->assertNotFound();
        $this->as(null, 'PUT', "addresses/{$theirs['id']}", ['city' => 'X', 'address_line' => 'Y', 'phone' => '0933123456'])->assertNotFound();
    }

    #[Test]
    public function required_fields_are_validated(): void
    {
        $this->assertApiError($this->as(null, 'POST', 'addresses', ['label' => 'Home']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['city', 'address_line', 'phone']);

        $this->guest('GET', 'addresses')->assertUnauthorized();
    }
}
