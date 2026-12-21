<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Events\ProgramRequestCreated;
use App\Modules\Gym\Events\ProgramRequestRejected;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\ProgramRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** F11 — program requests. */
class ProgramRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $playerUser;

    private Member $player;

    private User $coach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->playerUser = User::factory()->player()->create(['name' => 'Omar']);
        $this->player = Member::factory()->create(['user_id' => $this->playerUser->id, 'name' => 'Omar']);
        $this->coach = User::factory()->coach()->create(['name' => 'Coach Ali']);
    }

    private function ask(array $body = []): TestResponse
    {
        return $this->actingWithToken($this->playerUser)->postJson(self::API.'/program-requests', $body + [
            'type' => 'training', 'goal' => 'Build muscle', 'notes' => 'Three days a week',
        ]);
    }

    #[Test]
    public function a_player_asks_for_a_program_and_staff_are_told(): void
    {
        Event::fake([ProgramRequestCreated::class]);

        $this->ask()->assertCreated()
            ->assertJsonPath('data.player', ['id' => $this->player->id, 'name' => 'Omar'])
            ->assertJsonPath('data.type', 'training')
            ->assertJsonPath('data.goal', 'Build muscle')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.handled_by', null)
            ->assertJsonPath('data.fulfilled_at', null);

        Event::assertDispatched(ProgramRequestCreated::class);
    }

    #[Test]
    public function only_one_pending_request_per_type(): void
    {
        $this->ask()->assertCreated();
        $this->assertApiError($this->ask(), 409, 'already_pending_request');

        // Another type is fine.
        $this->ask(['type' => 'nutrition'])->assertCreated();

        // Once handled, the player may ask again.
        ProgramRequest::query()->where('type', 'training')->update(['status' => 'rejected']);
        $this->ask()->assertCreated();
    }

    #[Test]
    public function only_players_create_requests_and_see_their_own(): void
    {
        $this->assertApiError($this->actingWithToken($this->coach)->postJson(self::API.'/program-requests', ['type' => 'training']), 403, 'forbidden');
        $this->assertApiError($this->ask(['type' => 'diet']), 422, 'validation_failed')->assertJsonValidationErrors(['type']);

        $mine = $this->ask()->json('data.id');
        $otherUser = User::factory()->player()->create();
        $other = ProgramRequest::query()->create(['member_id' => Member::factory()->create(['user_id' => $otherUser->id])->id, 'type' => 'training']);

        $this->actingWithToken($this->playerUser)->getJson(self::API.'/me/program-requests')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $mine);

        $this->actingWithToken($this->playerUser)->getJson(self::API."/program-requests/{$mine}")->assertOk();
        $this->assertApiError($this->actingWithToken($this->playerUser)->getJson(self::API."/program-requests/{$other->id}"), 403, 'forbidden');
        $this->assertApiError($this->actingWithToken($this->playerUser)->getJson(self::API.'/program-requests'), 403, 'forbidden');
    }

    #[Test]
    public function staff_list_and_filter_requests(): void
    {
        $this->ask();
        $this->ask(['type' => 'nutrition']);
        ProgramRequest::query()->create(['member_id' => Member::factory()->create()->id, 'type' => 'training', 'status' => 'rejected']);

        $as = $this->actingWithToken($this->coach);
        $as->getJson(self::API.'/program-requests')->assertJsonPath('meta.total', 3);
        $as->getJson(self::API.'/program-requests?status=pending')->assertJsonPath('meta.total', 2);
        $as->getJson(self::API.'/program-requests?type=nutrition')->assertJsonPath('meta.total', 1);
        $as->getJson(self::API."/program-requests?player_id={$this->player->id}")->assertJsonPath('meta.total', 2);
    }

    #[Test]
    public function a_coach_rejects_a_pending_request_with_a_reason(): void
    {
        Event::fake([ProgramRequestRejected::class]);
        $id = $this->ask()->json('data.id');

        $this->assertApiError(
            $this->actingWithToken($this->coach)->postJson(self::API."/program-requests/{$id}/reject", ['reason' => '   ']),
            422,
            'reason_required',
        );

        $this->actingWithToken($this->coach)->postJson(self::API."/program-requests/{$id}/reject", ['reason' => 'Subscription expired'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.reject_reason', 'Subscription expired')
            ->assertJsonPath('data.handled_by', ['id' => $this->coach->id, 'name' => 'Coach Ali']);

        Event::assertDispatched(ProgramRequestRejected::class);

        // Not pending any more.
        $this->assertApiError(
            $this->actingWithToken($this->coach)->postJson(self::API."/program-requests/{$id}/reject", ['reason' => 'Again']),
            409,
            'conflict',
        );
    }
}
