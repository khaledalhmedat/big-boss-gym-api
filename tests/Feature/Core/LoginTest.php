<?php

namespace Tests\Feature\Core;

use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function login(array $overrides = [])
    {
        return $this->postJson(self::API.'/auth/login', array_merge([
            'phone' => '0999123456',
            'password' => 'password1',
            'device_name' => 'Pixel 8',
        ], $overrides));
    }

    #[Test]
    public function a_user_logs_in_and_receives_a_token_and_user(): void
    {
        $user = User::factory()->coach()->create(['phone' => '0999123456']);

        $response = $this->login()->assertOk()
            ->assertJsonStructure(['data' => ['token', 'token_type', 'user' => ['id', 'name', 'phone', 'role', 'status', 'permissions']]])
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.role', 'coach')
            ->assertJsonPath('data.token_type', 'Bearer');

        $this->assertSame('Pixel 8', $user->tokens()->first()->name);
        $this->assertNotNull($user->fresh()->last_login_at);

        // The token actually works.
        $this->withToken($response->json('data.token'))->getJson(self::API.'/me')->assertOk();
    }

    #[Test]
    public function the_phone_is_normalized_before_lookup(): void
    {
        User::factory()->create(['phone' => '0999123456']);

        $this->login(['phone' => '٠٩٩٩ ١٢٣-٤٥٦'])->assertOk();
    }

    #[Test]
    public function wrong_password_and_unknown_phone_return_the_same_error(): void
    {
        User::factory()->create(['phone' => '0999123456']);

        $wrongPassword = $this->assertApiError($this->login(['password' => 'wrong-pass1']), 422, 'invalid_credentials');
        $unknownPhone = $this->assertApiError($this->login(['phone' => '0988000000']), 422, 'invalid_credentials');

        $this->assertSame($wrongPassword->json('message'), $unknownPhone->json('message'));
    }

    #[Test]
    public function five_wrong_passwords_lock_the_account_temporarily(): void
    {
        $user = User::factory()->create(['phone' => '0999123456']);

        for ($i = 1; $i <= 4; $i++) {
            $this->assertApiError($this->login(['password' => 'wrong-pass1']), 422, 'invalid_credentials');
        }

        $this->assertApiError($this->login(['password' => 'wrong-pass1']), 429, 'account_locked')
            ->assertHeader('Retry-After');

        // Even the correct password is refused while locked.
        $this->assertApiError($this->login(), 429, 'account_locked');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.locked', 'subject_id' => $user->id]);

        // After the lock window the correct password works and the counter resets.
        $this->travel(16)->minutes();
        RateLimiter::clear('auth-ip:127.0.0.1');
        $this->login()->assertOk();
        $this->assertSame(0, $user->fresh()->failed_login_attempts);
        $this->assertNull($user->fresh()->locked_until);
    }

    #[Test]
    public function a_successful_login_resets_the_failure_counter(): void
    {
        $user = User::factory()->create(['phone' => '0999123456']);

        $this->login(['password' => 'wrong-pass1']);
        $this->login(['password' => 'wrong-pass1']);
        $this->assertSame(2, $user->fresh()->failed_login_attempts);

        $this->login()->assertOk();
        $this->assertSame(0, $user->fresh()->failed_login_attempts);
    }

    #[Test]
    public function a_disabled_account_cannot_log_in(): void
    {
        User::factory()->disabled()->create(['phone' => '0999123456']);

        $this->assertApiError($this->login(), 403, 'account_disabled');
    }

    #[Test]
    public function an_invited_account_without_password_cannot_log_in(): void
    {
        User::factory()->player()->invited()->create(['phone' => '0999123456']);

        $this->assertApiError($this->login(), 422, 'invalid_credentials');
    }

    #[Test]
    public function fields_are_required(): void
    {
        $this->assertApiError($this->postJson(self::API.'/auth/login', []), 422, 'validation_failed')
            ->assertJsonValidationErrors(['phone', 'password', 'device_name']);
    }

    #[Test]
    public function the_endpoint_is_rate_limited_per_ip(): void
    {
        config(['api.auth.phone_rate_per_minute' => 1000, 'api.auth.ip_rate_per_minute' => 3]);

        for ($i = 0; $i < 3; $i++) {
            $this->login(['phone' => '09880000'.$i.$i]);
        }

        $this->assertApiError($this->login(), 429, 'too_many_requests');
    }
}
