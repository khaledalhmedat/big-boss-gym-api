<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\Exercise;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\TrainingDay;
use App\Modules\Gym\Models\TrainingDayExercise;
use App\Modules\Gym\Models\TrainingProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** F09 — workout sessions, sets and progress. */
class WorkoutTest extends TestCase
{
    use RefreshDatabase;

    private User $coach;

    private Member $player;

    private TrainingProgram $program;

    private TrainingDay $day;

    private TrainingDayExercise $bench;

    private Exercise $benchExercise;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coach = User::factory()->coach()->create();
        $this->player = Member::factory()->create();
        $this->program = TrainingProgram::query()->create(['name' => 'Strength', 'level' => 'beginner']);
        $this->day = TrainingDay::query()->create(['training_program_id' => $this->program->id, 'name' => 'Day A', 'sort_order' => 1]);
        $this->benchExercise = Exercise::query()->create(['name' => 'Bench press', 'primary_muscle' => 'chest', 'equipment' => 'barbell']);
        $this->bench = TrainingDayExercise::query()->create([
            'training_program_day_id' => $this->day->id, 'exercise_id' => $this->benchExercise->id,
            'sort_order' => 1, 'sets' => 3, 'reps' => '8-12', 'rest_seconds' => 90,
        ]);
    }

    private function api(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->actingWithToken($this->coach)->json($method, self::API.$uri, $data);
    }

    private function beginWorkout(string $date = '2026-12-20'): int
    {
        return $this->api('POST', '/workout-sessions', [
            'player_id' => $this->player->id,
            'training_program_id' => $this->program->id,
            'training_program_day_id' => $this->day->id,
            'date' => $date,
        ])->assertCreated()->json('data.id');
    }

    private function set(int $session, int $number, int $reps, float $weight, ?float $rpe = null): TestResponse
    {
        return $this->api('PUT', "/workout-sessions/{$session}/performances", [
            'training_day_exercise_id' => $this->bench->id,
            'set_number' => $number, 'actual_reps' => $reps, 'actual_weight' => $weight, 'rpe' => $rpe,
        ]);
    }

    #[Test]
    public function a_session_starts_with_a_copy_of_the_days_exercises_and_no_sets(): void
    {
        $this->api('POST', '/workout-sessions', [
            'player_id' => $this->player->id, 'training_program_id' => $this->program->id,
            'training_program_day_id' => $this->day->id, 'date' => '2026-12-20',
        ])->assertCreated()
            ->assertJsonPath('data.player_id', $this->player->id)
            ->assertJsonPath('data.program_name', 'Strength')
            ->assertJsonPath('data.day_name', 'Day A')
            ->assertJsonPath('data.coach_note', null)
            ->assertJsonPath('data.exercises.0.id', $this->bench->id)
            ->assertJsonPath('data.exercises.0.exercise.name', 'Bench press')
            ->assertJsonPath('data.exercises.0.reps', '8-12')
            ->assertJsonPath('data.sets', []);
    }

    #[Test]
    public function the_day_must_belong_to_the_program(): void
    {
        $other = TrainingProgram::query()->create(['name' => 'Other', 'level' => 'advanced']);

        $this->assertApiError($this->api('POST', '/workout-sessions', [
            'player_id' => $this->player->id, 'training_program_id' => $other->id,
            'training_program_day_id' => $this->day->id, 'date' => '2026-12-20',
        ]), 422, 'validation_failed')->assertJsonValidationErrors(['training_program_day_id']);
    }

    #[Test]
    public function put_creates_a_set_then_updates_the_same_set(): void
    {
        $session = $this->beginWorkout();

        $id = $this->set($session, 1, 10, 60, 7.5)->assertCreated()
            ->assertJsonPath('data.actual_weight', 60)
            ->assertJsonPath('data.rpe', 7.5)
            ->json('data.id');

        $this->set($session, 1, 8, 62.5)->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.actual_reps', 8)
            ->assertJsonPath('data.actual_weight', 62.5)
            ->assertJsonPath('data.rpe', null);

        // Body-weight sets use weight 0.
        $this->set($session, 2, 15, 0)->assertCreated();

        $this->api('GET', "/workout-sessions/{$session}")->assertJsonCount(2, 'data.sets');
        $this->api('GET', "/players/{$this->player->id}/workout-sessions")
            ->assertJsonPath('data.0.sets_count', 2)
            ->assertJsonPath('data.0.day_name', 'Day A');

        $this->api('DELETE', "/performances/{$id}")->assertNoContent();
        $this->api('GET', "/workout-sessions/{$session}")->assertJsonCount(1, 'data.sets');
    }

    #[Test]
    public function sets_are_validated(): void
    {
        $session = $this->beginWorkout();

        $this->assertApiError($this->api('PUT', "/workout-sessions/{$session}/performances", [
            'training_day_exercise_id' => $this->bench->id, 'set_number' => 0, 'actual_reps' => 0, 'actual_weight' => -1, 'rpe' => 11,
        ]), 422, 'validation_failed')->assertJsonValidationErrors(['set_number', 'actual_reps', 'actual_weight', 'rpe']);

        // An exercise that is not part of this session.
        $this->assertApiError($this->api('PUT', "/workout-sessions/{$session}/performances", [
            'training_day_exercise_id' => 9999, 'set_number' => 1, 'actual_reps' => 5, 'actual_weight' => 20,
        ]), 422, 'validation_failed')->assertJsonValidationErrors(['training_day_exercise_id']);
    }

    #[Test]
    public function editing_the_program_later_does_not_change_old_sessions(): void
    {
        $session = $this->beginWorkout();
        $this->bench->update(['reps' => '5']);
        $this->day->update(['name' => 'Renamed']);

        $this->api('GET', "/workout-sessions/{$session}")
            ->assertJsonPath('data.day_name', 'Day A')
            ->assertJsonPath('data.exercises.0.reps', '8-12');
    }

    #[Test]
    public function the_coach_adds_a_note(): void
    {
        $session = $this->beginWorkout();

        $this->api('PATCH', "/workout-sessions/{$session}", ['coach_note' => 'Great form'])
            ->assertOk()->assertJsonPath('data.coach_note', 'Great form');
    }

    #[Test]
    public function progress_gives_the_best_set_and_one_point_per_day(): void
    {
        $first = $this->beginWorkout('2026-12-01');
        $this->set($first, 1, 10, 60, 7);
        $this->set($first, 2, 8, 70, 8);

        $second = $this->beginWorkout('2026-12-08');
        $this->set($second, 1, 6, 70);   // same weight as the best, fewer reps
        $this->set($second, 2, 10, 70, 9); // same weight, more reps → new best

        $this->api('GET', "/players/{$this->player->id}/exercises/{$this->benchExercise->id}/progress")
            ->assertOk()
            ->assertJsonPath('data.best', ['actual_weight' => 70, 'actual_reps' => 10, 'date' => '2026-12-08'])
            ->assertJsonPath('data.points', [
                ['date' => '2026-12-01', 'max_weight' => 70, 'total_reps' => 18, 'avg_rpe' => 7.5],
                ['date' => '2026-12-08', 'max_weight' => 70, 'total_reps' => 16, 'avg_rpe' => 9],
            ]);

        $this->api('GET', "/players/{$this->player->id}/exercises/{$this->benchExercise->id}/progress?from=2026-12-05")
            ->assertJsonCount(1, 'data.points');

        $this->api('GET', "/players/{$this->player->id}/exercises/{$this->benchExercise->id}/progress?to=2026-11-30")
            ->assertExactJson(['data' => ['best' => null, 'points' => []]]);
    }
}
