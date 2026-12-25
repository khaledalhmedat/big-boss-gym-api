<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Events\TrainingProgramAssigned;
use App\Modules\Gym\Models\Exercise;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\MemberTrainingProgram;
use App\Modules\Gym\Models\TrainingDay;
use App\Modules\Gym\Models\TrainingDayExercise;
use App\Modules\Gym\Models\TrainingProgram;
use App\Modules\Gym\Models\WorkoutSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Self-training: a player builds their own program and logs their workouts under /me. */
class SelfTrainingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Member $player;

    private User $coach;

    private Exercise $squat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00');
        $this->user = User::factory()->player()->create();
        $this->player = Member::factory()->create(['user_id' => $this->user->id]);
        $this->coach = User::factory()->coach()->create();
        $this->squat = Exercise::query()->create(['name' => 'Squat', 'primary_muscle' => 'legs', 'equipment' => 'barbell']);
    }

    private function me(string $method, string $uri, array $data = [], ?User $as = null): TestResponse
    {
        return $this->actingWithToken($as ?? $this->user)->json($method, self::API.'/me'.$uri, $data);
    }

    private function staff(string $method, string $uri, array $data = []): TestResponse
    {
        return $this->actingWithToken($this->coach)->json($method, self::API.$uri, $data);
    }

    /** @return array{0:int,1:int,2:int} program, day, day-exercise ids */
    private function buildOwnProgram(): array
    {
        $program = $this->me('POST', '/training-programs', ['name' => 'My split', 'weeks' => 6])->assertCreated()->json('data.id');
        $day = $this->me('POST', "/training-programs/{$program}/days", ['name' => 'Legs'])->assertCreated()->json('data.id');
        $item = $this->me('POST', "/training-days/{$day}/exercises", [
            'exercise_id' => $this->squat->id, 'sets' => 4, 'reps' => 8, 'rest_seconds' => 120,
        ])->assertCreated()->json('data.id');

        return [$program, $day, $item];
    }

    /** A second player with their own program, day and session. */
    private function otherPlayersData(): array
    {
        $member = Member::factory()->create(['user_id' => User::factory()->player()->create()->id]);
        $program = TrainingProgram::query()->create(['name' => 'Theirs', 'level' => 'beginner', 'owner_member_id' => $member->id]);
        $day = TrainingDay::query()->create(['training_program_id' => $program->id, 'name' => 'A', 'sort_order' => 1]);
        $item = TrainingDayExercise::query()->create([
            'training_program_day_id' => $day->id, 'exercise_id' => $this->squat->id, 'sort_order' => 1, 'sets' => 3, 'reps' => '10',
        ]);
        $session = WorkoutSession::query()->create([
            'member_id' => $member->id, 'training_program_id' => $program->id, 'training_program_day_id' => $day->id,
            'date' => '2026-12-19', 'program_name' => 'Theirs', 'day_name' => 'A', 'exercises' => [],
        ]);

        return compact('member', 'program', 'day', 'item', 'session');
    }

    #[Test]
    public function players_see_only_active_exercises(): void
    {
        Exercise::query()->create(['name' => 'Old machine', 'primary_muscle' => 'legs', 'equipment' => 'machine', 'active' => false]);

        $this->actingWithToken($this->user)->getJson(self::API.'/exercises')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Squat');
        // Asking for inactive ones changes nothing.
        $this->actingWithToken($this->user)->getJson(self::API.'/exercises?active=0')->assertJsonPath('meta.total', 1);
        // Staff still see everything; players still cannot edit the library.
        $this->staff('GET', '/exercises')->assertJsonPath('meta.total', 2);
        $this->assertApiError($this->actingWithToken($this->user)->postJson(self::API.'/exercises', ['name' => 'X']), 403, 'forbidden');
        $this->assertApiError($this->actingWithToken(User::factory()->create())->getJson(self::API.'/exercises'), 403, 'forbidden');
    }

    #[Test]
    public function a_new_own_program_becomes_the_current_program_without_a_notification(): void
    {
        Event::fake([TrainingProgramAssigned::class]);
        $club = TrainingProgram::query()->create(['name' => 'Club plan', 'level' => 'beginner']);
        $old = MemberTrainingProgram::query()->create([
            'member_id' => $this->player->id, 'training_program_id' => $club->id, 'start_date' => '2026-11-01', 'active' => true,
        ]);

        $this->me('POST', '/training-programs', ['name' => 'My split', 'goal' => 'strength', 'weeks' => 6])
            ->assertCreated()
            ->assertJsonPath('data.name', 'My split')
            ->assertJsonPath('data.level', 'beginner')
            ->assertJsonPath('data.weeks', 6)
            ->assertJsonPath('data.is_custom', true)
            ->assertJsonPath('data.created_by', 'player');

        $this->assertFalse($old->refresh()->active);
        $this->assertSame('2026-12-20', $old->end_date->toDateString());
        Event::assertNotDispatched(TrainingProgramAssigned::class);

        // Staff see it as the player's current program, marked as custom.
        $this->staff('GET', "/players/{$this->player->id}/training-programs")
            ->assertOk()
            ->assertJsonPath('data.current.program.name', 'My split')
            ->assertJsonPath('data.current.program.is_custom', true)
            ->assertJsonPath('data.current.start_date', '2026-12-20')
            ->assertJsonPath('data.history.0.program.is_custom', false);

        // ...and so does the player.
        $this->me('GET', '/training-program')->assertJsonPath('data.current.program.name', 'My split')->assertJsonPath('data.current.program.is_custom', true);

        // It stays out of the club's program list.
        $this->staff('GET', '/training-programs')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Club plan')
            ->assertJsonPath('data.0.is_custom', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'training.self_created']);
    }

    #[Test]
    public function own_program_is_validated(): void
    {
        $this->assertApiError($this->me('POST', '/training-programs', ['name' => 'X', 'level' => 'pro']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['name', 'level', 'weeks']);
    }

    #[Test]
    public function the_owner_builds_and_edits_days_and_exercises(): void
    {
        [$program, $day, $item] = $this->buildOwnProgram();

        $this->me('PATCH', "/training-day-exercises/{$item}", ['sets' => 5, 'reps' => '5', 'rest_seconds' => 180, 'notes' => 'Deep'])
            ->assertOk()->assertJsonPath('data.sets', 5)->assertJsonPath('data.notes', 'Deep');

        $this->staff('GET', "/training-programs/{$program}")
            ->assertJsonPath('data.days.0.name', 'Legs')
            ->assertJsonPath('data.days.0.exercises.0.reps', '5');

        $this->me('DELETE', "/training-day-exercises/{$item}")->assertNoContent();
        $this->me('DELETE', "/training-days/{$day}")->assertNoContent();
        $this->assertDatabaseMissing('training_program_days', ['id' => $day]);

        // Inactive exercises cannot be picked.
        $day = $this->me('POST', "/training-programs/{$program}/days", ['name' => 'Push'])->json('data.id');
        $retired = Exercise::query()->create(['name' => 'Retired', 'primary_muscle' => 'chest', 'equipment' => 'machine', 'active' => false]);
        $this->assertApiError($this->me('POST', "/training-days/{$day}/exercises", ['exercise_id' => $retired->id, 'sets' => 3, 'reps' => 10]), 422, 'validation_failed');
    }

    #[Test]
    public function club_and_coach_programs_cannot_be_edited_by_the_player(): void
    {
        $club = TrainingProgram::query()->create(['name' => 'Coach plan', 'level' => 'beginner']);
        $day = TrainingDay::query()->create(['training_program_id' => $club->id, 'name' => 'A', 'sort_order' => 1]);
        $item = TrainingDayExercise::query()->create([
            'training_program_day_id' => $day->id, 'exercise_id' => $this->squat->id, 'sort_order' => 1, 'sets' => 3, 'reps' => '10',
        ]);
        // Even when it is assigned to this player.
        MemberTrainingProgram::query()->create(['member_id' => $this->player->id, 'training_program_id' => $club->id, 'start_date' => '2026-12-01', 'active' => true]);

        $this->assertApiError($this->me('POST', "/training-programs/{$club->id}/days", ['name' => 'B']), 403, 'forbidden');
        $this->assertApiError($this->me('DELETE', "/training-days/{$day->id}"), 403, 'forbidden');
        $this->assertApiError($this->me('POST', "/training-days/{$day->id}/exercises", ['exercise_id' => $this->squat->id, 'sets' => 3, 'reps' => 10]), 403, 'forbidden');
        $this->assertApiError($this->me('PATCH', "/training-day-exercises/{$item->id}", ['sets' => 9]), 403, 'forbidden');
        $this->assertApiError($this->me('DELETE', "/training-day-exercises/{$item->id}"), 403, 'forbidden');
        $this->assertDatabaseHas('training_program_days', ['id' => $day->id]);

        // Missing records are 404, not 403.
        $this->assertApiError($this->me('DELETE', '/training-days/999999'), 404, 'not_found');
    }

    #[Test]
    public function another_players_program_and_sessions_are_forbidden(): void
    {
        $other = $this->otherPlayersData();

        $this->assertApiError($this->me('POST', "/training-programs/{$other['program']->id}/days", ['name' => 'B']), 403, 'forbidden');
        $this->assertApiError($this->me('DELETE', "/training-days/{$other['day']->id}"), 403, 'forbidden');
        $this->assertApiError($this->me('PATCH', "/training-day-exercises/{$other['item']->id}", ['sets' => 9]), 403, 'forbidden');
        $this->assertApiError($this->me('POST', '/workout-sessions', [
            'training_program_id' => $other['program']->id, 'training_program_day_id' => $other['day']->id, 'date' => '2026-12-20',
        ]), 403, 'forbidden');
        $this->assertApiError($this->me('PATCH', "/workout-sessions/{$other['session']->id}", ['player_note' => 'hi']), 403, 'forbidden');
        $this->assertApiError($this->me('PUT', "/workout-sessions/{$other['session']->id}/performances", [
            'training_day_exercise_id' => $other['item']->id, 'set_number' => 1, 'actual_reps' => 5, 'actual_weight' => 50,
        ]), 403, 'forbidden');

        $performance = $other['session']->performances()->create([
            'training_day_exercise_id' => $other['item']->id, 'exercise_id' => $this->squat->id, 'set_number' => 1, 'actual_reps' => 5, 'actual_weight' => 50,
        ]);
        $this->assertApiError($this->me('DELETE', "/performances/{$performance->id}"), 403, 'forbidden');

        // Staff cannot use /me routes.
        $this->assertApiError($this->me('POST', '/training-programs', ['name' => 'Nope', 'weeks' => 4], $this->coach), 403, 'forbidden');
    }

    #[Test]
    public function the_player_logs_a_workout_that_staff_can_follow(): void
    {
        [$program, $day, $item] = $this->buildOwnProgram();

        $session = $this->me('POST', '/workout-sessions', ['training_program_id' => $program, 'training_program_day_id' => $day, 'date' => '2026-12-20'])
            ->assertCreated()
            ->assertJsonPath('data.program_name', 'My split')
            ->assertJsonPath('data.exercises.0.exercise.name', 'Squat')
            ->assertJsonCount(0, 'data.sets')
            ->json('data.id');

        $performance = $this->me('PUT', "/workout-sessions/{$session}/performances", [
            'training_day_exercise_id' => $item, 'set_number' => 1, 'actual_reps' => 8, 'actual_weight' => 100, 'rpe' => 8,
        ])->assertCreated()->json('data.id');
        $this->me('PUT', "/workout-sessions/{$session}/performances", [
            'training_day_exercise_id' => $item, 'set_number' => 1, 'actual_reps' => 8, 'actual_weight' => 105,
        ])->assertOk();
        $this->me('PUT', "/workout-sessions/{$session}/performances", [
            'training_day_exercise_id' => $item, 'set_number' => 2, 'actual_reps' => 6, 'actual_weight' => 105,
        ])->assertCreated();

        $this->me('PATCH', "/workout-sessions/{$session}", ['player_note' => 'Felt strong'])
            ->assertOk()->assertJsonPath('data.player_note', 'Felt strong')->assertJsonPath('data.coach_note', null);

        $this->me('DELETE', "/performances/{$performance}")->assertNoContent();

        // Staff follow the session, its sets and the player's note.
        $this->staff('GET', "/players/{$this->player->id}/workout-sessions")->assertJsonPath('meta.total', 1);
        $this->staff('GET', "/workout-sessions/{$session}")
            ->assertJsonCount(1, 'data.sets')
            ->assertJsonPath('data.player_note', 'Felt strong');
        $this->me('GET', "/workout-sessions/{$session}")->assertJsonPath('data.player_note', 'Felt strong');
    }

    #[Test]
    public function the_player_can_log_on_an_assigned_coach_program(): void
    {
        $club = TrainingProgram::query()->create(['name' => 'Coach plan', 'level' => 'beginner']);
        $day = TrainingDay::query()->create(['training_program_id' => $club->id, 'name' => 'A', 'sort_order' => 1]);
        $body = ['training_program_id' => $club->id, 'training_program_day_id' => $day->id, 'date' => '2026-12-20'];

        // Not assigned → forbidden.
        $this->assertApiError($this->me('POST', '/workout-sessions', $body), 403, 'forbidden');

        MemberTrainingProgram::query()->create(['member_id' => $this->player->id, 'training_program_id' => $club->id, 'start_date' => '2026-12-01', 'active' => true]);
        $this->me('POST', '/workout-sessions', $body)->assertCreated();

        // The day must belong to the program.
        [$own, $ownDay] = $this->buildOwnProgram();
        $this->assertApiError($this->me('POST', '/workout-sessions', ['training_program_id' => $own, 'training_program_day_id' => $day->id, 'date' => '2026-12-20']), 422, 'validation_failed');
    }

    #[Test]
    public function staff_cannot_assign_another_players_custom_program(): void
    {
        [$program] = $this->buildOwnProgram();
        $someoneElse = Member::factory()->create();

        $this->assertApiError($this->staff('POST', "/players/{$someoneElse->id}/training-programs", [
            'training_program_id' => $program, 'start_date' => '2026-12-20',
        ]), 422, 'validation_failed');
    }
}
