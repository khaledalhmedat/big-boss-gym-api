<?php

namespace Tests\Feature\Core;

use App\Modules\Core\Events\AccountActivated;
use App\Modules\Core\Models\ActivationCode;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\ActivationCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ActivationTest extends TestCase
{
    use RefreshDatabase;

    private User $player;

    private string $code;

    protected function setUp(): void
    {
        parent::setUp();

        $this->player = User::factory()->player()->invited()->create(['phone' => '0999123456']);
        $this->code = app(ActivationCodeService::class)->issue($this->player)->code;
    }

    private function activate(array $overrides = [])
    {
        return $this->postJson(self::API.'/auth/activate', array_merge([
            'phone' => '0999123456',
            'code' => $this->code,
            'password' => 'newpass123',
        ], $overrides));
    }

    #[Test]
    public function an_invited_player_activates_with_the_code(): void
    {
        Event::fake([AccountActivated::class]);

        $this->activate()->assertOk()
            ->assertJsonStructure(['data' => ['token', 'user']])
            ->assertJsonPath('data.user.role', 'player')
            ->assertJsonPath('data.user.status', 'active');

        $this->player->refresh();
        $this->assertTrue($this->player->isActive());
        $this->assertNotNull(ActivationCode::query()->firstOrFail()->used_at);
        Event::assertDispatched(AccountActivated::class, fn ($e) => $e->user->is($this->player));
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.activated', 'subject_id' => $this->player->id]);

        // The new password now works for a normal login.
        $this->postJson(self::API.'/auth/login', [
            'phone' => '0999123456', 'password' => 'newpass123', 'device_name' => 'x',
        ])->assertOk();
    }

    #[Test]
    public function an_invited_coach_activates_too(): void
    {
        $coach = User::factory()->coach()->invited()->create(['phone' => '0988123456']);
        $code = app(ActivationCodeService::class)->issue($coach)->code;

        $this->activate(['phone' => '0988123456', 'code' => $code])->assertOk()
            ->assertJsonPath('data.user.role', 'coach');
    }

    #[Test]
    public function the_code_is_case_and_separator_insensitive(): void
    {
        $typed = strtolower(substr($this->code, 0, 4).'-'.substr($this->code, 4));

        $this->activate(['code' => $typed])->assertOk();
    }

    #[Test]
    public function the_code_is_single_use(): void
    {
        $this->activate()->assertOk();

        $this->assertApiError($this->activate(['password' => 'another123']), 422, 'invalid_activation_code');
    }

    #[Test]
    public function the_code_is_bound_to_the_players_phone(): void
    {
        User::factory()->player()->invited()->create(['phone' => '0988000000']);

        $this->assertApiError($this->activate(['phone' => '0988000000']), 422, 'invalid_activation_code');
        $this->assertTrue($this->player->fresh()->isInvited());
    }

    #[Test]
    public function an_expired_code_is_rejected(): void
    {
        $this->travel(7)->days();
        $this->travel(1)->minutes();

        $this->assertApiError($this->activate(), 422, 'activation_code_expired');
        $this->assertTrue($this->player->fresh()->isInvited());
    }

    #[Test]
    public function five_wrong_codes_lock_activation_for_15_minutes(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->assertApiError($this->activate(['code' => 'ZZZZZZZZ']), 422, 'invalid_activation_code');
        }

        $this->assertApiError($this->activate(['code' => 'ZZZZZZZZ']), 429, 'activation_locked')
            ->assertHeader('Retry-After');

        // Even the right code is refused while locked.
        $this->assertApiError($this->activate(), 429, 'activation_locked');
        $this->assertTrue($this->player->fresh()->isInvited());

        $this->travel(16)->minutes();
        $this->activate()->assertOk();
    }

    #[Test]
    public function regenerating_a_code_cancels_the_previous_one(): void
    {
        $new = app(ActivationCodeService::class)->issue($this->player)->code;

        $this->assertApiError($this->activate(), 422, 'invalid_activation_code');
        $this->activate(['code' => $new])->assertOk();
    }

    #[Test]
    public function only_a_hash_of_the_code_is_stored(): void
    {
        $stored = ActivationCode::query()->firstOrFail();

        $this->assertNotSame($this->code, $stored->code_hash);
        $this->assertStringNotContainsString($this->code, json_encode($stored->getAttributes()));
    }

    #[Test]
    public function an_already_active_account_cannot_be_activated(): void
    {
        User::factory()->player()->create(['phone' => '0977123456']);

        $this->assertApiError($this->activate(['phone' => '0977123456']), 422, 'invalid_activation_code');
    }

    #[Test]
    public function a_customer_account_cannot_be_activated(): void
    {
        User::factory()->customer()->invited()->create(['phone' => '0977123456']);

        $this->assertApiError($this->activate(['phone' => '0977123456']), 422, 'invalid_activation_code');
    }

    #[Test]
    public function the_new_password_must_be_strong(): void
    {
        $this->assertApiError($this->activate(['password' => '123']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['password']);
    }
}
