<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Events\TrainingProgramAssigned;
use App\Modules\Gym\Models\Exercise;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\ProgramRequest;
use App\Modules\Gym\Models\TrainingDay;
use App\Modules\Gym\Models\TrainingProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** F08 — exercises, programs (days → exercises) and assigning them to players. */
class TrainingTest extends TestCase
{
    use RefreshDatabase;

    private User $coach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coach = User::factory()->coach()->create();
    }

    private function api(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->actingWithToken($this->coach)->json($method, self::API.$uri, $data);
    }

    private function exercise(array $attributes = []): Exercise
    {
        return Exercise::query()->create($attributes + ['name' => 'Bench press', 'primary_muscle' => 'chest', 'equipment' => 'barbell']);
    }

    private function program(array $attributes = []): TrainingProgram
    {
        return TrainingProgram::query()->create($attributes + ['name' => 'Strength', 'level' => 'beginner', 'weeks' => 8]);
    }

    // ---- Exercises -----------------------------------------------------------

    #[Test]
    public function a_coach_manages_the_exercise_library(): void
    {
        $id = $this->api('POST', '/exercises', [
            'name' => 'Bench press', 'primary_muscle' => 'chest', 'secondary_muscles' => ['triceps', 'shoulders'],
            'type' => 'strength', 'equipment' => 'barbell', 'instructions' => 'Lower to chest',
        ])->assertCreated()
            ->assertJsonPath('data.secondary_muscles', ['triceps', 'shoulders'])
            ->assertJsonPath('data.active', true)
            ->json('data.id');

        $this->api('PUT', "/exercises/{$id}", ['name' => 'Incline bench', 'primary_muscle' => 'chest'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Incline bench')
            ->assertJsonPath('data.secondary_muscles', []);

        $this->api('PATCH', "/exercises/{$id}/active", ['active' => false])->assertOk()->assertJsonPath('data.active', false);

        $this->assertApiError($this->api('POST', '/exercises', ['name' => '']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['name', 'primary_muscle']);
    }

    #[Test]
    public function exercises_are_filtered(): void
    {
        $this->exercise(['secondary_muscles' => ['triceps']]);
        $this->exercise(['name' => 'Squat', 'primary_muscle' => 'legs', 'equipment' => 'barbell', 'type' => 'strength']);
        $this->exercise(['name' => 'Push-up', 'primary_muscle' => 'chest', 'equipment' => 'bodyweight', 'active' => false]);

        $this->api('GET', '/exercises?muscle=triceps')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Bench press');
        $this->api('GET', '/exercises?muscle=chest')->assertJsonPath('meta.total', 2);
        $this->api('GET', '/exercises?equipment=barbell')->assertJsonPath('meta.total', 2);
        $this->api('GET', '/exercises?type=strength')->assertJsonPath('meta.total', 1);
        $this->api('GET', '/exercises?active=0')->assertJsonPath('meta.total', 1);
        $this->api('GET', '/exercises?q=squ')->assertJsonPath('data.0.name', 'Squat');
    }

    // ---- Programs, days, day exercises ----------------------------------------

    #[Test]
    public function a_coach_builds_a_program_with_ordered_days_and_exercises(): void
    {
        $bench = $this->exercise();
        $squat = $this->exercise(['name' => 'Squat', 'primary_muscle' => 'legs']);

        $programId = $this->api('POST', '/training-programs', ['name' => 'Strength', 'level' => 'beginner', 'weeks' => 8, 'goal' => 'strength'])
            ->assertCreated()
            ->assertJsonPath('data.days_count', 0)
            ->json('data.id');

        $dayA = $this->api('POST', "/training-programs/{$programId}/days", ['name' => 'Day A'])
            ->assertCreated()->assertJsonPath('data.sort_order', 1)->assertJsonPath('data.exercises', [])->json('data.id');
        $dayB = $this->api('POST', "/training-programs/{$programId}/days", ['name' => 'Day B'])
            ->assertJsonPath('data.sort_order', 2)->json('data.id');

        $first = $this->api('POST', "/training-days/{$dayA}/exercises", ['exercise_id' => $bench->id, 'sets' => 4, 'reps' => '8-12', 'rest_seconds' => 90])
            ->assertCreated()
            ->assertJsonPath('data.exercise', ['id' => $bench->id, 'name' => 'Bench press', 'primary_muscle' => 'chest', 'equipment' => 'barbell'])
            ->assertJsonPath('data.sets', 4)
            ->assertJsonPath('data.reps', '8-12')
            ->json('data.id');
        $second = $this->api('POST', "/training-days/{$dayA}/exercises", ['exercise_id' => $squat->id, 'sets' => 3, 'reps' => 10])
            ->assertJsonPath('data.reps', '10')
            ->assertJsonPath('data.sort_order', 2)
            ->json('data.id');

        // Move the second exercise up: the day's list comes back in the new order.
        $this->api('POST', "/training-day-exercises/{$second}/move", ['direction' => 'up'])
            ->assertOk()
            ->assertJsonPath('data.0.id', $second)
            ->assertJsonPath('data.1.id', $first);

        // Moving the first day up changes nothing.
        $this->api('POST', "/training-days/{$dayA}/move", ['direction' => 'up'])->assertJsonPath('data.0.id', $dayA);
        $this->api('POST', "/training-days/{$dayA}/move", ['direction' => 'down'])
            ->assertJsonPath('data.0.id', $dayB)
            ->assertJsonPath('data.1.id', $dayA)
            ->assertJsonPath('data.1.exercises.0.id', $second);

        $this->api('PATCH', "/training-day-exercises/{$first}", ['sets' => 5, 'notes' => 'Slow'])
            ->assertOk()->assertJsonPath('data.sets', 5)->assertJsonPath('data.reps', '8-12');

        $this->api('GET', "/training-programs/{$programId}")
            ->assertOk()
            ->assertJsonPath('data.days_count', 2)
            ->assertJsonPath('data.days.0.name', 'Day B')
            ->assertJsonPath('data.days.1.exercises.1.notes', 'Slow');

        // Deleting a day takes its exercises with it and closes the gap in the order.
        $this->api('DELETE', "/training-days/{$dayB}")->assertNoContent();
        $this->assertSame(1, TrainingDay::query()->find($dayA)->sort_order);
        $this->api('DELETE', "/training-day-exercises/{$second}")->assertNoContent();
        $this->api('GET', "/training-programs/{$programId}")->assertJsonPath('data.days.0.exercises.0.sort_order', 1);
    }

    #[Test]
    public function inactive_exercises_cannot_be_added_to_a_day(): void
    {
        $day = TrainingDay::query()->create(['training_program_id' => $this->program()->id, 'name' => 'A', 'sort_order' => 1]);
        $inactive = $this->exercise(['active' => false]);

        $this->assertApiError(
            $this->api('POST', "/training-days/{$day->id}/exercises", ['exercise_id' => $inactive->id, 'sets' => 3, 'reps' => '10']),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['exercise_id']);
    }

    #[Test]
    public function programs_are_listed_and_filtered(): void
    {
        $this->program();
        $this->program(['name' => 'Cutting', 'active' => false]);

        $this->api('GET', '/training-programs')->assertJsonPath('meta.total', 2);
        $this->api('GET', '/training-programs?active=1')->assertJsonPath('meta.total', 1);
        $this->api('GET', '/training-programs?q=cut')->assertJsonPath('data.0.name', 'Cutting');

        $this->assertApiError($this->api('POST', '/training-programs', ['name' => 'X Y', 'level' => 'pro']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['level']);
    }

    // ---- Assignments ---------------------------------------------------------

    #[Test]
    public function a_new_assignment_closes_the_previous_one(): void
    {
        Event::fake([TrainingProgramAssigned::class]);
        $player = Member::factory()->create();
        $first = $this->program();
        $second = $this->program(['name' => 'Hypertrophy']);

        $firstId = $this->api('POST', "/players/{$player->id}/training-programs", ['training_program_id' => $first->id, 'start_date' => '2026-11-01'])
            ->assertCreated()
            ->assertJsonPath('data.program.name', 'Strength')
            ->assertJsonPath('data.active', true)
            ->json('data.id');

        $request = ProgramRequest::query()->create(['member_id' => $player->id, 'type' => 'training', 'status' => 'pending']);

        $this->api('POST', "/players/{$player->id}/training-programs", [
            'training_program_id' => $second->id, 'start_date' => '2026-12-01', 'end_date' => '2027-02-01', 'request_id' => $request->id,
        ])->assertCreated()->assertJsonPath('data.request_id', $request->id);

        // The request is now fulfilled by this coach.
        $request->refresh();
        $this->assertSame('fulfilled', $request->status->value);
        $this->assertSame($this->coach->id, $request->handled_by);
        $this->assertNotNull($request->fulfilled_at);

        $this->api('GET', "/players/{$player->id}/training-programs")
            ->assertOk()
            ->assertJsonPath('data.current.program.name', 'Hypertrophy')
            ->assertJsonPath('data.current.end_date', '2027-02-01')
            ->assertJsonCount(1, 'data.history')
            ->assertJsonPath('data.history.0.id', $firstId)
            ->assertJsonPath('data.history.0.active', false)
            ->assertJsonPath('data.history.0.end_date', '2026-12-01');

        Event::assertDispatchedTimes(TrainingProgramAssigned::class, 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'training.assigned']);
    }

    #[Test]
    public function request_id_must_be_a_pending_training_request_of_the_same_player(): void
    {
        $player = Member::factory()->create();
        $program = $this->program();
        $nutrition = ProgramRequest::query()->create(['member_id' => $player->id, 'type' => 'nutrition', 'status' => 'pending']);
        $otherPlayers = ProgramRequest::query()->create(['member_id' => Member::factory()->create()->id, 'type' => 'training', 'status' => 'pending']);
        $rejected = ProgramRequest::query()->create(['member_id' => $player->id, 'type' => 'training', 'status' => 'rejected']);

        foreach ([$nutrition->id, $otherPlayers->id, $rejected->id, 99999] as $requestId) {
            $this->assertApiError(
                $this->api('POST', "/players/{$player->id}/training-programs", [
                    'training_program_id' => $program->id, 'start_date' => '2026-12-01', 'request_id' => $requestId,
                ]),
                422,
                'validation_failed',
            )->assertJsonValidationErrors(['request_id']);
        }

        // Nothing was assigned.
        $this->api('GET', "/players/{$player->id}/training-programs")->assertJsonPath('data.current', null);
    }

    #[Test]
    public function an_inactive_program_cannot_be_assigned(): void
    {
        $player = Member::factory()->create();
        $inactive = $this->program(['active' => false]);

        $this->assertApiError(
            $this->api('POST', "/players/{$player->id}/training-programs", ['training_program_id' => $inactive->id, 'start_date' => '2026-12-01']),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['training_program_id']);

        $this->api('GET', "/players/{$player->id}/training-programs")->assertExactJson(['data' => ['current' => null, 'history' => []]]);
    }

    #[Test]
    public function an_assignment_can_be_ended_or_reactivated(): void
    {
        $player = Member::factory()->create();
        $oldId = $this->api('POST', "/players/{$player->id}/training-programs", ['training_program_id' => $this->program()->id, 'start_date' => '2026-11-01'])->json('data.id');
        $newId = $this->api('POST', "/players/{$player->id}/training-programs", ['training_program_id' => $this->program()->id, 'start_date' => '2026-12-01'])->json('data.id');

        $this->api('PATCH', "/member-training-programs/{$newId}", ['end_date' => '2026-12-31'])
            ->assertOk()->assertJsonPath('data.end_date', '2026-12-31')->assertJsonPath('data.active', true);

        // Re-activating the old one closes the current one.
        $this->api('PATCH', "/member-training-programs/{$oldId}", ['active' => true])->assertOk()->assertJsonPath('data.active', true);
        $this->api('GET', "/players/{$player->id}/training-programs")->assertJsonPath('data.current.id', $oldId);
    }

    #[Test]
    public function players_cannot_use_the_staff_training_endpoints(): void
    {
        $as = $this->actingWithToken(User::factory()->player()->create());

        // Players may read the exercise library (self-training), but not change it or see the club's programs.
        $this->assertApiError($as->postJson(self::API.'/exercises', ['name' => 'X']), 403, 'forbidden');
        $this->assertApiError($as->getJson(self::API.'/training-programs'), 403, 'forbidden');
    }
}
