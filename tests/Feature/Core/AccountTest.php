<?php

namespace Tests\Feature\Core;

use App\Modules\Core\Contracts\PlayerIdResolver;
use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function guests_get_401_in_the_unified_format(): void
    {
        $this->assertApiError($this->getJson(self::API.'/me'), 401, 'unauthenticated');
        $this->assertApiError($this->withToken('garbage')->getJson(self::API.'/me'), 401, 'unauthenticated');
    }

    #[Test]
    public function me_returns_the_user_and_player_id_for_players(): void
    {
        $player = User::factory()->player()->create();
        $this->app->instance(PlayerIdResolver::class, new class implements PlayerIdResolver
        {
            public function forUser(User $user): ?int
            {
                return 42;
            }
        });

        $this->actingWithToken($player)->getJson(self::API.'/me')->assertOk()
            ->assertJsonPath('data.user.id', $player->id)
            ->assertJsonPath('data.user.permissions', $player->permissions())
            ->assertJsonPath('data.player_id', 42);
    }

    #[Test]
    public function me_returns_null_player_id_for_other_roles(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingWithToken($admin)->getJson(self::API.'/me')->assertOk()
            ->assertJsonPath('data.user.role', 'admin')
            ->assertJsonPath('data.player_id', null);
    }

    #[Test]
    public function a_user_updates_name_and_phone(): void
    {
        $user = User::factory()->create(['phone' => '0999000001']);

        $this->actingWithToken($user)->putJson(self::API.'/me', ['name' => 'New Name', 'phone' => '0999000002'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.phone', '0999000002');

        $this->assertDatabaseHas('audit_logs', ['action' => 'account.phone_changed', 'subject_id' => $user->id]);
    }

    #[Test]
    public function keeping_the_same_phone_is_not_a_conflict(): void
    {
        $user = User::factory()->create(['phone' => '0999000001']);

        $this->actingWithToken($user)->putJson(self::API.'/me', ['name' => 'Same', 'phone' => '0999000001'])->assertOk();
    }

    #[Test]
    public function another_users_phone_returns_phone_taken(): void
    {
        User::factory()->create(['phone' => '0999000002']);
        $user = User::factory()->create(['phone' => '0999000001']);

        $this->assertApiError(
            $this->actingWithToken($user)->putJson(self::API.'/me', ['name' => 'X Y', 'phone' => '0999000002']),
            422,
            'phone_taken',
        );
    }

    #[Test]
    public function the_role_cannot_be_changed_through_me(): void
    {
        $user = User::factory()->customer()->create();

        $this->actingWithToken($user)->putJson(self::API.'/me', [
            'name' => 'Hacker', 'phone' => $user->phone, 'role' => 'admin',
        ])->assertOk()->assertJsonPath('data.role', 'customer');
    }

    #[Test]
    public function changing_the_password_revokes_other_tokens_but_keeps_the_current_one(): void
    {
        $user = User::factory()->create();
        $otherDevice = $user->createToken('old-phone')->plainTextToken;
        $current = $user->createToken('this-phone')->plainTextToken;

        $this->withToken($current)->putJson(self::API.'/me/password', [
            'current_password' => 'password1',
            'new_password' => 'brandnew99',
        ])->assertNoContent();

        $this->assertTrue(Hash::check('brandnew99', $user->fresh()->password));
        $this->assertSame(['this-phone'], $user->tokens()->pluck('name')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.password_changed', 'subject_id' => $user->id]);

        $this->app['auth']->forgetGuards();
        $this->assertApiError($this->withToken($otherDevice)->getJson(self::API.'/me'), 401, 'unauthenticated');
    }

    #[Test]
    public function a_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->assertApiError(
            $this->actingWithToken($user)->putJson(self::API.'/me/password', [
                'current_password' => 'not-it-123',
                'new_password' => 'brandnew99',
            ]),
            422,
            'invalid_current_password',
        )->assertJsonValidationErrors(['current_password']);
    }

    #[Test]
    public function the_new_password_must_differ_and_be_strong(): void
    {
        $user = User::factory()->create();

        $this->assertApiError(
            $this->actingWithToken($user)->putJson(self::API.'/me/password', [
                'current_password' => 'password1',
                'new_password' => 'password1',
            ]),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['new_password']);
    }

    #[Test]
    public function logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $other = $user->createToken('tablet')->plainTextToken;
        $current = $user->createToken('phone')->plainTextToken;

        $this->withToken($current)->postJson(self::API.'/auth/logout')->assertNoContent();

        $this->app['auth']->forgetGuards();
        $this->assertApiError($this->withToken($current)->getJson(self::API.'/me'), 401, 'unauthenticated');

        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson(self::API.'/me')->assertOk();
    }

    #[Test]
    public function a_disabled_user_with_a_leftover_token_is_refused(): void
    {
        $user = User::factory()->disabled()->create();

        $this->assertApiError($this->actingWithToken($user)->getJson(self::API.'/me'), 403, 'account_disabled');
        $this->assertSame(0, $user->tokens()->count());
    }
}
