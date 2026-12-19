<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Events\AppointmentSaved;
use App\Modules\Gym\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AppointmentTest extends TestCase
{
    use RefreshDatabase;

    private User $coach;

    private Member $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coach = User::factory()->coach()->create(['name' => 'Coach Ali']);
        $this->player = Member::factory()->create(['name' => 'Omar']);
    }

    private function book(array $body = []): TestResponse
    {
        return $this->actingWithToken($this->coach)->postJson(self::API.'/appointments', $body + [
            'player_id' => $this->player->id,
            'trainer_id' => $this->coach->id,
            'date' => '2026-12-22',
            'time' => '17:30',
            'type' => 'assessment',
            'notes' => 'Bring shoes',
        ]);
    }

    #[Test]
    public function a_coach_books_a_scheduled_appointment_and_the_player_will_be_notified(): void
    {
        Event::fake([AppointmentSaved::class]);

        $this->book()->assertCreated()
            ->assertJsonPath('data.player', ['id' => $this->player->id, 'name' => 'Omar'])
            ->assertJsonPath('data.trainer', ['id' => $this->coach->id, 'name' => 'Coach Ali'])
            ->assertJsonPath('data.date', '2026-12-22')
            ->assertJsonPath('data.time', '17:30')
            ->assertJsonPath('data.type', 'assessment')
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.notes', 'Bring shoes');

        Event::assertDispatched(AppointmentSaved::class, fn ($e) => $e->created === true);
    }

    #[Test]
    public function the_trainer_must_be_staff_and_input_must_be_valid(): void
    {
        $player = User::factory()->player()->create();
        $disabledCoach = User::factory()->coach()->disabled()->create();

        foreach ([$player->id, $disabledCoach->id] as $trainerId) {
            $this->assertApiError($this->book(['trainer_id' => $trainerId]), 422, 'validation_failed')
                ->assertJsonValidationErrors(['trainer_id']);
        }

        $this->assertApiError($this->book(['time' => '5pm', 'type' => 'yoga', 'date' => '22-12-2026']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['time', 'type', 'date']);

        // An admin can be the trainer.
        $this->book(['trainer_id' => User::factory()->admin()->create()->id])->assertCreated();
    }

    #[Test]
    public function finished_appointments_cannot_change(): void
    {
        $id = $this->book()->json('data.id');

        $this->actingWithToken($this->coach)->putJson(self::API."/appointments/{$id}", [
            'player_id' => $this->player->id, 'trainer_id' => $this->coach->id,
            'date' => '2026-12-23', 'time' => '18:00', 'type' => 'follow_up',
        ])->assertOk()
            ->assertJsonPath('data.date', '2026-12-23')
            ->assertJsonPath('data.notes', null);

        $this->actingWithToken($this->coach)->patchJson(self::API."/appointments/{$id}/status", ['status' => 'completed'])
            ->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertApiError(
            $this->actingWithToken($this->coach)->patchJson(self::API."/appointments/{$id}/status", ['status' => 'cancelled']),
            409,
            'conflict',
        );
        $this->assertApiError(
            $this->actingWithToken($this->coach)->putJson(self::API."/appointments/{$id}", [
                'player_id' => $this->player->id, 'trainer_id' => $this->coach->id,
                'date' => '2026-12-24', 'time' => '18:00', 'type' => 'follow_up',
            ]),
            409,
            'conflict',
        );
    }

    #[Test]
    public function lists_are_filtered(): void
    {
        $this->book();
        $this->book(['date' => '2026-12-25', 'player_id' => Member::factory()->create()->id]);
        $cancelled = $this->book(['date' => '2026-12-26'])->json('data.id');
        $this->actingWithToken($this->coach)->patchJson(self::API."/appointments/{$cancelled}/status", ['status' => 'cancelled']);

        $as = $this->actingWithToken($this->coach);
        $as->getJson(self::API.'/appointments')->assertJsonPath('meta.total', 3);
        $as->getJson(self::API.'/appointments?date=2026-12-22')->assertJsonPath('meta.total', 1);
        $as->getJson(self::API.'/appointments?from=2026-12-23&to=2026-12-26')->assertJsonPath('meta.total', 2);
        $as->getJson(self::API.'/appointments?status=cancelled')->assertJsonPath('meta.total', 1);
        $as->getJson(self::API."/appointments?trainer_id={$this->coach->id}")->assertJsonPath('meta.total', 3);
        $as->getJson(self::API."/players/{$this->player->id}/appointments")->assertJsonPath('meta.total', 2);

        $this->assertApiError(
            $this->actingWithToken(User::factory()->player()->create())->getJson(self::API.'/appointments'),
            403,
            'forbidden',
        );
    }
}
