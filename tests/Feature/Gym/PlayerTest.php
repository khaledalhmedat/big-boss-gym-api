<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Events\AccountActivated;
use App\Modules\Core\Models\User;
use App\Modules\Gym\Listeners\MarkMemberAccountActive;
use App\Modules\Gym\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PlayerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $coach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->coach = User::factory()->coach()->create(['name' => 'Coach Ali']);
    }

    /** Creates a player through the API and returns data { player, activation }. */
    private function createPlayer(array $body = [], ?User $as = null): array
    {
        return $this->actingWithToken($as ?? $this->admin)->postJson(self::API.'/players', $body + [
            'name' => 'Player Omar',
            'phone' => '0995000001',
            'coach_id' => $this->coach->id,
            'join_date' => '2026-12-01',
        ])->assertCreated()->json('data');
    }

    private function activate(string $phone, string $code): TestResponse
    {
        return $this->flushHeaders()->postJson(self::API.'/auth/activate', [
            'phone' => $phone,
            'code' => $code,
            'password' => 'secret123',
            'device_name' => 'phone',
        ]);
    }

    // ---- Permissions ---------------------------------------------------------

    #[Test]
    public function only_admins_and_coaches_can_use_player_endpoints(): void
    {
        $member = Member::factory()->create();

        foreach ([User::factory()->player()->create(), User::factory()->create()] as $user) {
            $this->assertApiError($this->actingWithToken($user)->getJson(self::API.'/players'), 403, 'forbidden');
            $this->assertApiError($this->actingWithToken($user)->getJson(self::API."/players/{$member->id}"), 403, 'forbidden');
        }

        $this->assertApiError($this->flushHeaders()->getJson(self::API.'/players'), 401, 'unauthenticated');

        $this->actingWithToken($this->coach)->getJson(self::API.'/players')->assertOk();
    }

    #[Test]
    public function coaches_can_freeze_but_only_admins_issue_a_new_code(): void
    {
        $member = Member::factory()->create();

        // v2: freezing is open to coaches.
        $this->actingWithToken($this->coach)->patchJson(self::API."/players/{$member->id}/status", ['status' => 'frozen'])
            ->assertOk()
            ->assertJsonPath('data.status', 'frozen');

        // v2: a new activation code is admin only.
        $this->assertApiError(
            $this->actingWithToken($this->coach)->postJson(self::API."/players/{$member->id}/activation-code"),
            403,
            'forbidden',
        );
    }

    // ---- Create & activate ---------------------------------------------------

    #[Test]
    public function a_coach_creates_a_player_who_then_activates_the_account(): void
    {
        $data = $this->createPlayer(as: $this->coach);

        $this->assertSame('pending', $data['player']['account_status']);
        $this->assertSame('active', $data['player']['status']);
        $this->assertSame('2026-12-01', $data['player']['join_date']);
        $this->assertSame(['id' => $this->coach->id, 'name' => 'Coach Ali'], $data['player']['coach']);
        $this->assertNull($data['player']['subscription']);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $data['activation']['code']);

        $user = User::query()->findOrFail($data['player']['user_id']);
        $this->assertSame('player', $user->role->value);
        $this->assertSame('invited', $user->status->value);
        $this->assertDatabaseHas('audit_logs', ['action' => 'player.created', 'user_id' => $this->coach->id]);

        // The player activates in the app: the member becomes active, /me knows the player id.
        $token = $this->activate('0995000001', $data['activation']['code'])->assertOk()->json('data.token');

        $this->assertSame('active', Member::query()->find($data['player']['id'])->account_status->value);
        $this->withToken($token)->getJson(self::API.'/me')->assertJsonPath('data.player_id', $data['player']['id']);
    }

    #[Test]
    public function activation_is_all_or_nothing(): void
    {
        $data = $this->createPlayer();

        // If anything fails during activation, nothing is saved: account invited, member
        // pending, code still unused.
        Event::listen(AccountActivated::class, fn () => throw new \RuntimeException('database hiccup'));
        $this->activate('0995000001', $data['activation']['code'])->assertStatus(500);
        Event::forget(AccountActivated::class);
        Event::listen(AccountActivated::class, MarkMemberAccountActive::class);

        $this->assertSame('invited', User::query()->find($data['player']['user_id'])->status->value);
        $this->assertSame('pending', Member::query()->find($data['player']['id'])->account_status->value);
        $this->activate('0995000001', $data['activation']['code'])->assertOk();
    }

    #[Test]
    public function coach_and_join_date_are_optional(): void
    {
        $data = $this->actingWithToken($this->admin)->postJson(self::API.'/players', ['name' => 'No Coach', 'phone' => '0995000009'])
            ->assertCreated()
            ->json('data.player');

        $this->assertNull($data['coach']);
        $this->assertSame(now()->toDateString(), $data['join_date']);
    }

    #[Test]
    public function create_rejects_a_used_phone_and_a_bad_coach(): void
    {
        $this->assertApiError(
            $this->actingWithToken($this->admin)->postJson(self::API.'/players', ['name' => 'Dup', 'phone' => $this->coach->phone]),
            422,
            'phone_taken',
        )->assertJsonValidationErrors(['phone']);

        $disabledCoach = User::factory()->coach()->disabled()->create();
        $notACoach = User::factory()->player()->create();

        foreach ([$disabledCoach->id, $notACoach->id, 99999] as $coachId) {
            $this->assertApiError(
                $this->actingWithToken($this->admin)->postJson(self::API.'/players', ['name' => 'X Y', 'phone' => '0995000002', 'coach_id' => $coachId]),
                422,
                'validation_failed',
            )->assertJsonValidationErrors(['coach_id']);
        }

        $this->assertApiError(
            $this->actingWithToken($this->admin)->postJson(self::API.'/players', ['name' => 'X Y', 'phone' => '0995000002', 'join_date' => '01/12/2026']),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['join_date']);

        $this->assertSame(0, Member::query()->count());
    }

    // ---- List & show ---------------------------------------------------------

    #[Test]
    public function list_is_paginated_and_filtered(): void
    {
        $other = User::factory()->coach()->create();
        Member::factory()->create(['name' => 'Rami', 'phone' => '0996000001', 'coach_id' => $this->coach->id]);
        Member::factory()->create(['name' => 'Hadi', 'phone' => '0996000002', 'coach_id' => $other->id, 'account_status' => 'active']);
        Member::factory()->create(['name' => 'Omar', 'phone' => '0996000003', 'coach_id' => $this->coach->id]);

        // Coaches see every player by default.
        $this->actingWithToken($this->coach)->getJson(self::API.'/players?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta', ['page' => 1, 'per_page' => 2, 'total' => 3, 'last_page' => 2]);

        $this->actingWithToken($this->coach)->getJson(self::API."/players?coach_id={$this->coach->id}")
            ->assertJsonCount(2, 'data');

        $this->actingWithToken($this->admin)->getJson(self::API.'/players?account_status=active')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Hadi');

        $this->actingWithToken($this->admin)->getJson(self::API.'/players?q=6000003')
            ->assertJsonPath('data.0.name', 'Omar');

        $this->assertApiError(
            $this->actingWithToken($this->admin)->getJson(self::API.'/players?account_status=nope'),
            422,
            'validation_failed',
        );
    }

    #[Test]
    public function show_returns_the_player_with_counts(): void
    {
        $member = Member::factory()->create(['coach_id' => $this->coach->id]);

        $this->actingWithToken($this->coach)->getJson(self::API."/players/{$member->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $member->id)
            ->assertJsonPath('data.coach.name', 'Coach Ali')
            ->assertJsonStructure(['data' => ['counts']]);

        $this->assertApiError($this->actingWithToken($this->coach)->getJson(self::API.'/players/99999'), 404, 'not_found');
    }

    // ---- Update --------------------------------------------------------------

    #[Test]
    public function updating_a_player_also_updates_the_login_phone(): void
    {
        $data = $this->createPlayer();
        $id = $data['player']['id'];
        $other = User::factory()->coach()->create();

        $this->actingWithToken($this->coach)->putJson(self::API."/players/{$id}", [
            'name' => 'Omar Updated',
            'phone' => '0995000099',
            'coach_id' => $other->id,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Omar Updated')
            ->assertJsonPath('data.phone', '0995000099')
            ->assertJsonPath('data.coach.id', $other->id);

        $user = User::query()->findOrFail($data['player']['user_id']);
        $this->assertSame('0995000099', $user->phone);
        $this->assertSame('Omar Updated', $user->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'player.coach_changed']);

        // The code is bound to the player, so it works with the new phone.
        $this->activate('0995000099', $data['activation']['code'])->assertOk();
    }

    #[Test]
    public function update_rejects_a_phone_used_by_someone_else(): void
    {
        $data = $this->createPlayer();

        // Same phone as before is fine.
        $this->actingWithToken($this->admin)->putJson(self::API."/players/{$data['player']['id']}", ['name' => 'Same', 'phone' => '0995000001'])
            ->assertOk()
            ->assertJsonPath('data.coach', null);

        $this->assertApiError(
            $this->actingWithToken($this->admin)->putJson(self::API."/players/{$data['player']['id']}", ['name' => 'X Y', 'phone' => $this->admin->phone]),
            422,
            'phone_taken',
        );
    }

    #[Test]
    public function a_player_changing_their_phone_in_the_app_updates_the_member(): void
    {
        $data = $this->createPlayer();
        $token = $this->activate('0995000001', $data['activation']['code'])->json('data.token');

        $this->withToken($token)->putJson(self::API.'/me', ['name' => 'Omar New', 'phone' => '0995000077'])->assertOk();

        $member = Member::query()->findOrFail($data['player']['id']);
        $this->assertSame('0995000077', $member->phone);
        $this->assertSame('Omar New', $member->name);
    }

    // ---- Status --------------------------------------------------------------

    #[Test]
    public function admin_freezes_and_unfreezes_a_player(): void
    {
        $member = Member::factory()->create();

        $this->actingWithToken($this->admin)->patchJson(self::API."/players/{$member->id}/status", ['status' => 'frozen'])
            ->assertOk()
            ->assertJsonPath('data.status', 'frozen');

        $this->actingWithToken($this->admin)->patchJson(self::API."/players/{$member->id}/status", ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('audit_logs', ['action' => 'player.frozen']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'player.unfrozen']);

        $this->assertApiError(
            $this->actingWithToken($this->admin)->patchJson(self::API."/players/{$member->id}/status", ['status' => 'disabled']),
            422,
            'validation_failed',
        );
    }

    // ---- Activation code -----------------------------------------------------

    #[Test]
    public function a_new_code_cancels_the_previous_one(): void
    {
        $data = $this->createPlayer();

        $new = $this->actingWithToken($this->admin)->postJson(self::API."/players/{$data['player']['id']}/activation-code")
            ->assertOk()
            ->assertJsonStructure(['data' => ['code', 'expires_at']])
            ->json('data.code');

        $this->assertApiError($this->activate('0995000001', $data['activation']['code']), 422, 'invalid_activation_code');
        $this->activate('0995000001', $new)->assertOk();

        // Already active: no more codes.
        $this->assertApiError(
            $this->actingWithToken($this->admin)->postJson(self::API."/players/{$data['player']['id']}/activation-code"),
            409,
            'activation_not_allowed',
        );
    }

    #[Test]
    public function deleting_the_code_cancels_it(): void
    {
        $data = $this->createPlayer();
        $url = self::API."/players/{$data['player']['id']}/activation-code";

        $this->actingWithToken($this->coach)->deleteJson($url)->assertNoContent();
        $this->actingWithToken($this->coach)->deleteJson($url)->assertNoContent();

        $this->assertApiError($this->activate('0995000001', $data['activation']['code']), 422, 'invalid_activation_code');
        $this->assertDatabaseHas('audit_logs', ['action' => 'activation_code.revoked']);
    }

    // ---- Timeline ------------------------------------------------------------

    #[Test]
    public function timeline_lists_what_happened_to_the_player_newest_first(): void
    {
        $data = $this->createPlayer();
        $id = $data['player']['id'];
        $this->activate('0995000001', $data['activation']['code'])->assertOk();
        $this->actingWithToken($this->admin)->patchJson(self::API."/players/{$id}/status", ['status' => 'frozen'])->assertOk();

        // Another player's history must not show up.
        $this->createPlayer(['phone' => '0995000555']);

        $response = $this->actingWithToken($this->coach)->withHeader('Accept-Language', 'ar')
            ->getJson(self::API."/players/{$id}/timeline")
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonStructure(['data' => [['type', 'icon', 'text', 'at']]]);

        $this->assertSame(
            ['player.frozen', 'account.activated', 'player.created', 'activation_code.issued'],
            array_column($response->json('data'), 'type'),
        );
        $this->assertSame('جُمّد اللاعب', $response->json('data.0.text'));
        $this->assertSame('pause', $response->json('data.0.icon'));
    }
}
