<?php

namespace Tests\Feature\Core;

use App\Modules\Core\Models\DeviceToken;
use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DeviceTokenTest extends TestCase
{
    use RefreshDatabase;

    private const FCM = 'fcm:APA91bH_example-Token_123';

    #[Test]
    public function a_user_registers_a_device_token(): void
    {
        $user = User::factory()->create();

        $this->actingWithToken($user)->postJson(self::API.'/device-tokens', [
            'token' => self::FCM, 'platform' => 'android',
        ])->assertNoContent();

        $this->assertDatabaseHas('device_tokens', ['user_id' => $user->id, 'token' => self::FCM, 'platform' => 'android']);
    }

    #[Test]
    public function registering_the_same_token_twice_does_not_duplicate_it(): void
    {
        $user = User::factory()->create();

        $this->actingWithToken($user)->postJson(self::API.'/device-tokens', ['token' => self::FCM, 'platform' => 'android']);
        $this->actingWithToken($user)->postJson(self::API.'/device-tokens', ['token' => self::FCM, 'platform' => 'android']);

        $this->assertSame(1, DeviceToken::query()->count());
    }

    #[Test]
    public function a_token_moves_to_the_user_who_logged_in_last_on_the_device(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->actingWithToken($first)->postJson(self::API.'/device-tokens', ['token' => self::FCM, 'platform' => 'ios']);
        $this->app['auth']->forgetGuards();
        $this->actingWithToken($second)->postJson(self::API.'/device-tokens', ['token' => self::FCM, 'platform' => 'ios']);

        $this->assertDatabaseHas('device_tokens', ['token' => self::FCM, 'user_id' => $second->id]);
        $this->assertSame(1, DeviceToken::query()->count());
    }

    #[Test]
    public function the_platform_is_validated(): void
    {
        $user = User::factory()->create();

        $this->assertApiError(
            $this->actingWithToken($user)->postJson(self::API.'/device-tokens', ['token' => self::FCM, 'platform' => 'symbian']),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['platform']);
    }

    #[Test]
    public function a_user_deletes_their_own_token(): void
    {
        $user = User::factory()->create();
        $user->deviceTokens()->create(['token' => self::FCM, 'platform' => 'android']);

        $this->actingWithToken($user)->deleteJson(self::API.'/device-tokens/'.urlencode(self::FCM))->assertNoContent();

        $this->assertDatabaseMissing('device_tokens', ['token' => self::FCM]);
    }

    #[Test]
    public function a_user_cannot_delete_someone_elses_token(): void
    {
        $owner = User::factory()->create();
        $owner->deviceTokens()->create(['token' => self::FCM, 'platform' => 'android']);
        $intruder = User::factory()->create();

        $this->actingWithToken($intruder)->deleteJson(self::API.'/device-tokens/'.urlencode(self::FCM))->assertNoContent();

        $this->assertDatabaseHas('device_tokens', ['token' => self::FCM, 'user_id' => $owner->id]);
    }

    #[Test]
    public function guests_cannot_manage_tokens(): void
    {
        $this->assertApiError(
            $this->postJson(self::API.'/device-tokens', ['token' => self::FCM, 'platform' => 'android']),
            401,
            'unauthenticated',
        );
    }
}
