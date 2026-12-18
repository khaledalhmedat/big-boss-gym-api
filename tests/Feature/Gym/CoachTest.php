<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CoachTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function makeCoach(array $attributes = []): User
    {
        $coach = User::factory()->coach()->create($attributes);
        $coach->coachProfile()->create(['specialty' => 'Fitness']);

        return $coach;
    }

    private function createCoachViaApi(array $body = []): array
    {
        return $this->actingWithToken($this->admin)->postJson(self::API.'/coaches', $body + [
            'name' => 'Coach Sami',
            'phone' => '0991000001',
            'specialty' => 'Crossfit',
            'bio' => 'Ten years of experience',
        ])->assertCreated()->json('data');
    }

    // ---- Permissions ---------------------------------------------------------

    #[Test]
    public function only_admins_can_manage_coaches(): void
    {
        $coach = $this->makeCoach();

        foreach ([User::factory()->coach()->create(), User::factory()->player()->create(), User::factory()->create()] as $user) {
            $this->assertApiError($this->actingWithToken($user)->getJson(self::API.'/coaches'), 403, 'forbidden');
            $this->assertApiError($this->actingWithToken($user)->postJson(self::API.'/coaches', []), 403, 'forbidden');
            $this->assertApiError($this->actingWithToken($user)->patchJson(self::API."/coaches/{$coach->id}/status", ['status' => 'disabled']), 403, 'forbidden');
        }

        $this->assertApiError($this->flushHeaders()->getJson(self::API.'/coaches'), 401, 'unauthenticated');
    }

    #[Test]
    public function lookup_is_open_to_admins_and_coaches_only(): void
    {
        $active = $this->makeCoach(['name' => 'Ali']);
        $this->makeCoach(['name' => 'Basel'])->forceFill(['status' => 'disabled'])->save();

        $this->actingWithToken($this->admin)->getJson(self::API.'/lookups/coaches')
            ->assertOk()
            ->assertExactJson(['data' => [['id' => $active->id, 'name' => 'Ali']]]);

        $this->actingWithToken($active)->getJson(self::API.'/lookups/coaches')->assertOk();

        $this->assertApiError(
            $this->actingWithToken(User::factory()->player()->create())->getJson(self::API.'/lookups/coaches'),
            403,
            'forbidden',
        );
    }

    // ---- Create --------------------------------------------------------------

    #[Test]
    public function admin_creates_an_invited_coach_with_a_one_time_code(): void
    {
        $data = $this->createCoachViaApi(['phone' => '099 100 0001']);

        $this->assertSame('invited', $data['coach']['status']);
        $this->assertSame('0991000001', $data['coach']['phone']);
        $this->assertSame('Crossfit', $data['coach']['specialty']);
        $this->assertSame(0, $data['coach']['players_count']);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $data['activation']['code']);
        $this->assertNotNull($data['activation']['expires_at']);

        // Only a hash is stored, never the code itself.
        $this->assertDatabaseMissing('activation_codes', ['code_hash' => $data['activation']['code']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'coach.created', 'user_id' => $this->admin->id]);

        // The coach can now activate the account with that code.
        $this->postJson(self::API.'/auth/activate', [
            'phone' => '0991000001',
            'code' => $data['activation']['code'],
            'password' => 'secret123',
        ])->assertOk();

        $this->assertSame('active', User::query()->find($data['coach']['id'])->status->value);
    }

    #[Test]
    public function create_validates_input_and_rejects_a_used_phone(): void
    {
        $this->assertApiError(
            $this->actingWithToken($this->admin)->postJson(self::API.'/coaches', ['name' => '', 'phone' => 'abc']),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['name', 'phone']);

        $response = $this->actingWithToken($this->admin)->postJson(self::API.'/coaches', [
            'name' => 'Someone',
            'phone' => $this->admin->phone,
        ]);

        $this->assertApiError($response, 422, 'phone_taken')->assertJsonValidationErrors(['phone']);
        $this->assertSame(1, User::query()->count());
    }

    // ---- List & show ---------------------------------------------------------

    #[Test]
    public function list_is_paginated_and_filtered_by_search_and_status(): void
    {
        $this->makeCoach(['name' => 'Rami Coach', 'phone' => '0992000001']);
        $this->makeCoach(['name' => 'Hadi Coach', 'phone' => '0992000002', 'status' => 'disabled']);
        $this->makeCoach(['name' => 'Omar Coach', 'phone' => '0992000003']);

        $this->actingWithToken($this->admin)->getJson(self::API.'/coaches?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta', ['page' => 1, 'per_page' => 2, 'total' => 3, 'last_page' => 2]);

        $this->actingWithToken($this->admin)->getJson(self::API.'/coaches?q=rami')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Rami Coach');

        $this->actingWithToken($this->admin)->getJson(self::API.'/coaches?q=2000003')
            ->assertJsonPath('data.0.name', 'Omar Coach');

        $this->actingWithToken($this->admin)->getJson(self::API.'/coaches?status=disabled')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Hadi Coach');

        $this->assertApiError(
            $this->actingWithToken($this->admin)->getJson(self::API.'/coaches?status=wrong'),
            422,
            'validation_failed',
        );
    }

    #[Test]
    public function show_returns_the_coach_with_players(): void
    {
        $coach = $this->makeCoach();
        Member::factory()->count(2)->create(['coach_id' => $coach->id]);
        Member::factory()->create(); // another coach's player

        $this->actingWithToken($this->admin)->getJson(self::API."/coaches/{$coach->id}")
            ->assertOk()
            ->assertJsonPath('data.players_count', 2)
            ->assertJsonCount(2, 'data.players')
            ->assertJsonStructure(['data' => ['players' => [['id', 'name', 'phone', 'join_date', 'status', 'account_status']]]]);
    }

    #[Test]
    public function a_user_who_is_not_a_coach_is_not_found(): void
    {
        $player = User::factory()->player()->create();

        $this->assertApiError($this->actingWithToken($this->admin)->getJson(self::API."/coaches/{$player->id}"), 404, 'not_found');
        $this->assertApiError($this->actingWithToken($this->admin)->getJson(self::API.'/coaches/99999'), 404, 'not_found');
    }

    // ---- Update --------------------------------------------------------------

    #[Test]
    public function admin_updates_a_coach(): void
    {
        $coach = $this->makeCoach();

        $this->actingWithToken($this->admin)->putJson(self::API."/coaches/{$coach->id}", [
            'name' => 'New Name',
            'phone' => '0993000001',
            'specialty' => 'Yoga',
            'bio' => null,
        ])->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.phone', '0993000001')
            ->assertJsonPath('data.specialty', 'Yoga')
            ->assertJsonPath('data.bio', null);

        // Keeping the same phone is fine; taking someone else's is not.
        $this->actingWithToken($this->admin)->putJson(self::API."/coaches/{$coach->id}", ['name' => 'New Name', 'phone' => '0993000001'])
            ->assertOk();

        $this->assertApiError(
            $this->actingWithToken($this->admin)->putJson(self::API."/coaches/{$coach->id}", ['name' => 'X Y', 'phone' => $this->admin->phone]),
            422,
            'phone_taken',
        );
    }

    // ---- Status --------------------------------------------------------------

    #[Test]
    public function disabling_a_coach_signs_them_out_and_keeps_their_data(): void
    {
        $coach = $this->makeCoach();
        Member::factory()->create(['coach_id' => $coach->id]);
        $token = $coach->createToken('phone')->plainTextToken;

        $this->actingWithToken($this->admin)->patchJson(self::API."/coaches/{$coach->id}/status", ['status' => 'disabled'])
            ->assertOk()
            ->assertJsonPath('data.status', 'disabled')
            ->assertJsonPath('data.players_count', 1);

        $this->assertSame(0, $coach->tokens()->count());
        $this->assertApiError($this->withToken($token)->getJson(self::API.'/me'), 401, 'unauthenticated');
        $this->assertApiError(
            $this->flushHeaders()->postJson(self::API.'/auth/login', ['phone' => $coach->phone, 'password' => 'password1', 'device_name' => 'phone']),
            403,
            'account_disabled',
        );

        // Enabling again lets them log in.
        $this->actingWithToken($this->admin)->patchJson(self::API."/coaches/{$coach->id}/status", ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->postJson(self::API.'/auth/login', ['phone' => $coach->phone, 'password' => 'password1', 'device_name' => 'phone'])->assertOk();
    }

    #[Test]
    public function a_disabled_coach_who_never_activated_goes_back_to_invited(): void
    {
        $data = $this->createCoachViaApi();
        $id = $data['coach']['id'];

        $this->actingWithToken($this->admin)->patchJson(self::API."/coaches/{$id}/status", ['status' => 'disabled'])->assertOk();

        // The old code was cancelled when the coach was disabled.
        $this->assertApiError($this->postJson(self::API.'/auth/activate', [
            'phone' => '0991000001',
            'code' => $data['activation']['code'],
            'password' => 'secret123',
        ]), 422, 'invalid_activation_code');

        $this->actingWithToken($this->admin)->patchJson(self::API."/coaches/{$id}/status", ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'invited');
    }

    #[Test]
    public function status_only_accepts_active_or_disabled(): void
    {
        $coach = $this->makeCoach();

        $this->assertApiError(
            $this->actingWithToken($this->admin)->patchJson(self::API."/coaches/{$coach->id}/status", ['status' => 'invited']),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['status']);
    }

    // ---- Activation code -----------------------------------------------------

    #[Test]
    public function a_new_code_cancels_the_previous_one(): void
    {
        $data = $this->createCoachViaApi();
        $id = $data['coach']['id'];

        $new = $this->actingWithToken($this->admin)->postJson(self::API."/coaches/{$id}/activation-code")
            ->assertOk()
            ->assertJsonStructure(['data' => ['code', 'expires_at']])
            ->json('data.code');

        $this->assertNotSame($data['activation']['code'], $new);

        $this->assertApiError($this->postJson(self::API.'/auth/activate', [
            'phone' => '0991000001', 'code' => $data['activation']['code'], 'password' => 'secret123',
        ]), 422, 'invalid_activation_code');

        $this->postJson(self::API.'/auth/activate', [
            'phone' => '0991000001', 'code' => $new, 'password' => 'secret123',
        ])->assertOk();
    }

    #[Test]
    public function an_activated_coach_cannot_get_a_new_code(): void
    {
        $coach = $this->makeCoach();

        $this->assertApiError(
            $this->actingWithToken($this->admin)->postJson(self::API."/coaches/{$coach->id}/activation-code"),
            409,
            'activation_not_allowed',
        );
    }

    // ---- Reassign players ----------------------------------------------------

    #[Test]
    public function admin_moves_all_players_to_another_coach(): void
    {
        $from = $this->makeCoach();
        $to = $this->makeCoach();
        Member::factory()->count(3)->create(['coach_id' => $from->id]);
        Member::factory()->create(['coach_id' => $to->id]);

        $this->actingWithToken($this->admin)->postJson(self::API."/coaches/{$from->id}/reassign-players", ['to_coach_id' => $to->id])
            ->assertOk()
            ->assertExactJson(['data' => ['moved_count' => 3]]);

        $this->assertSame(0, Member::query()->where('coach_id', $from->id)->count());
        $this->assertSame(4, Member::query()->where('coach_id', $to->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'coach.players_reassigned']);
    }

    #[Test]
    public function players_cannot_move_to_the_same_a_disabled_or_a_non_coach(): void
    {
        $from = $this->makeCoach();
        $disabled = $this->makeCoach(['status' => 'disabled']);
        $player = User::factory()->player()->create();

        foreach ([$from->id, $disabled->id, $player->id, 99999, null] as $target) {
            $this->assertApiError(
                $this->actingWithToken($this->admin)->postJson(self::API."/coaches/{$from->id}/reassign-players", ['to_coach_id' => $target]),
                422,
                'validation_failed',
            )->assertJsonValidationErrors(['to_coach_id']);
        }
    }
}
