<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\Appointment;
use App\Modules\Gym\Models\Attendance;
use App\Modules\Gym\Models\Exercise;
use App\Modules\Gym\Models\Food;
use App\Modules\Gym\Models\Measurement;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\MemberNutritionPlan;
use App\Modules\Gym\Models\MemberTrainingProgram;
use App\Modules\Gym\Models\NutritionMeal;
use App\Modules\Gym\Models\NutritionMealFood;
use App\Modules\Gym\Models\NutritionPlan;
use App\Modules\Gym\Models\Performance;
use App\Modules\Gym\Models\Plan;
use App\Modules\Gym\Models\Subscription;
use App\Modules\Gym\Models\TrainingDay;
use App\Modules\Gym\Models\TrainingDayExercise;
use App\Modules\Gym\Models\TrainingProgram;
use App\Modules\Gym\Models\WorkoutSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** F13 — the player app (/me): own data only, players only, no amounts. */
class MeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Member $player;

    private User $coach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00'); // noon in Damascus
        $this->user = User::factory()->player()->create(['name' => 'Omar']);
        $this->player = Member::factory()->create(['user_id' => $this->user->id, 'name' => 'Omar']);
        $this->coach = User::factory()->coach()->create(['name' => 'Coach Ali']);
    }

    private function me(string $uri): TestResponse
    {
        return $this->actingWithToken($this->user)->getJson(self::API.'/me/'.$uri);
    }

    private function subscribe(string $start, string $end, string $paid = '100.00'): Subscription
    {
        $plan = Plan::query()->firstOrCreate(['name' => 'Monthly'], ['months' => 1, 'price' => '100.00']);

        return Subscription::query()->create([
            'member_id' => $this->player->id, 'plan_id' => $plan->id, 'start_date' => $start, 'end_date' => $end,
            'price' => '100.00', 'paid' => $paid, 'status' => $paid === '100.00' ? 'active' : 'pending_payment',
        ]);
    }

    #[Test]
    public function only_players_can_use_me_routes(): void
    {
        foreach ([$this->coach, User::factory()->admin()->create(), User::factory()->create()] as $other) {
            $this->assertApiError($this->actingWithToken($other)->getJson(self::API.'/me/home'), 403, 'forbidden');
        }

        // A player account without a member row.
        $this->assertApiError($this->actingWithToken(User::factory()->player()->create())->getJson(self::API.'/me/home'), 403, 'forbidden');
    }

    #[Test]
    public function home_shows_the_players_own_summary(): void
    {
        $this->subscribe('2026-12-01', '2027-01-01');
        foreach (['2026-12-01', '2026-12-02', '2026-12-04', '2026-11-30'] as $date) {
            Attendance::query()->create(['member_id' => $this->player->id, 'date' => $date, 'time' => '09:00:00']);
        }
        Measurement::query()->create(['member_id' => $this->player->id, 'date' => '2026-12-10', 'weight' => 82.5]);
        Appointment::query()->create(['member_id' => $this->player->id, 'trainer_id' => $this->coach->id, 'date' => '2026-12-22', 'time' => '17:00:00', 'type' => 'assessment', 'status' => 'scheduled']);
        Appointment::query()->create(['member_id' => $this->player->id, 'trainer_id' => $this->coach->id, 'date' => '2026-12-15', 'time' => '17:00:00', 'type' => 'assessment', 'status' => 'scheduled']);
        Appointment::query()->create(['member_id' => $this->player->id, 'trainer_id' => $this->coach->id, 'date' => '2026-12-23', 'time' => '17:00:00', 'type' => 'assessment', 'status' => 'cancelled']);

        $this->me('home')
            ->assertOk()
            ->assertJsonPath('data.player', ['id' => $this->player->id, 'name' => 'Omar'])
            ->assertJsonPath('data.subscription', ['status' => 'active', 'end_date' => '2027-01-01', 'days_left' => 12])
            ->assertJsonPath('data.attendance_month', ['month' => '2026-12', 'days' => [1, 2, 4], 'count' => 3])
            ->assertJsonPath('data.measurement_latest.weight', 82.5)
            ->assertJsonCount(1, 'data.appointments_upcoming')
            ->assertJsonPath('data.appointments_upcoming.0.date', '2026-12-22');
    }

    #[Test]
    public function home_works_for_a_new_player_with_nothing_yet(): void
    {
        $this->me('home')
            ->assertOk()
            ->assertJsonPath('data.subscription', null)
            ->assertJsonPath('data.measurement_latest', null)
            ->assertJsonPath('data.attendance_month.count', 0)
            ->assertJsonPath('data.appointments_upcoming', []);
    }

    #[Test]
    public function subscription_has_history_and_never_amounts(): void
    {
        $this->subscribe('2026-10-01', '2026-11-01');
        $this->subscribe('2026-12-01', '2027-01-01', '40.00');

        $response = $this->me('subscription')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending_payment')
            ->assertJsonPath('data.end_date', '2027-01-01')
            ->assertJsonPath('data.plan', ['name' => 'Monthly', 'months' => 1])
            ->assertJsonPath('data.start_date', '2026-12-01')
            ->assertJsonPath('data.history', [['plan' => ['name' => 'Monthly'], 'start_date' => '2026-10-01', 'end_date' => '2026-11-01', 'status' => 'active']]);

        $this->assertStringNotContainsString('price', $response->getContent());
        $this->assertStringNotContainsString('paid', $response->getContent());
        $this->assertStringNotContainsString('remaining', $response->getContent());
    }

    #[Test]
    public function attendance_has_days_and_count_beside_data_and_meta(): void
    {
        foreach (['2026-12-01', '2026-12-03', '2026-11-30'] as $date) {
            Attendance::query()->create(['member_id' => $this->player->id, 'date' => $date, 'time' => '09:15:00']);
        }

        $this->me('attendance')
            ->assertOk()
            ->assertJsonPath('days', [1, 3])
            ->assertJsonPath('count', 2)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.date', '2026-12-03')
            ->assertJsonPath('data.0.time', '09:15')
            ->assertJsonStructure(['data' => [['id', 'date', 'time']]]);

        $this->me('attendance?month=2026-11')->assertJsonPath('days', [30]);
    }

    #[Test]
    public function measurements_have_latest_delta_and_series_oldest_first(): void
    {
        Measurement::query()->create(['member_id' => $this->player->id, 'date' => '2026-11-01', 'weight' => 84, 'waist' => 92]);
        Measurement::query()->create(['member_id' => $this->player->id, 'date' => '2026-12-01', 'weight' => 82.5]);

        $this->me('measurements')
            ->assertOk()
            ->assertJsonPath('data.0.date', '2026-12-01')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('latest_delta.weight', -1.5)
            ->assertJsonPath('latest_delta.waist', null)
            ->assertJsonPath('series', [
                'weight' => [['date' => '2026-11-01', 'value' => 84], ['date' => '2026-12-01', 'value' => 82.5]],
                'waist' => [['date' => '2026-11-01', 'value' => 92]],
            ]);
    }

    #[Test]
    public function training_program_shows_the_current_program_with_days(): void
    {
        $this->me('training-program')->assertExactJson(['data' => ['current' => null]]);

        $program = TrainingProgram::query()->create(['name' => 'Strength', 'level' => 'beginner', 'weeks' => 8]);
        $day = TrainingDay::query()->create(['training_program_id' => $program->id, 'name' => 'Day A', 'sort_order' => 1]);
        $exercise = Exercise::query()->create(['name' => 'Bench press', 'primary_muscle' => 'chest']);
        TrainingDayExercise::query()->create(['training_program_day_id' => $day->id, 'exercise_id' => $exercise->id, 'sort_order' => 1, 'sets' => 3, 'reps' => '8-12']);
        MemberTrainingProgram::query()->create(['member_id' => $this->player->id, 'training_program_id' => $program->id, 'start_date' => '2026-12-01', 'active' => true]);

        $this->me('training-program')
            ->assertOk()
            ->assertJsonPath('data.current.program.name', 'Strength')
            ->assertJsonPath('data.current.program.level', 'beginner')
            ->assertJsonPath('data.current.days.0.name', 'Day A')
            ->assertJsonPath('data.current.days.0.exercises.0.exercise.name', 'Bench press')
            ->assertJsonPath('data.current.start_date', '2026-12-01')
            ->assertJsonPath('data.current.end_date', null);
    }

    #[Test]
    public function nutrition_plan_shows_meals_and_totals(): void
    {
        $this->me('nutrition-plan')->assertExactJson(['data' => ['current' => null]]);

        $plan = NutritionPlan::query()->create(['name' => 'Cutting', 'goal' => 'fat loss', 'calories' => 2000]);
        $meal = NutritionMeal::query()->create(['nutrition_plan_id' => $plan->id, 'name' => 'Lunch', 'sort_order' => 1]);
        $food = Food::query()->create(['name' => 'Rice', 'unit' => '100 g', 'calories' => 130, 'protein' => 2.7, 'carbs' => 28, 'fat' => 0.3]);
        NutritionMealFood::query()->create(['nutrition_meal_id' => $meal->id, 'food_id' => $food->id, 'quantity' => 2]);
        MemberNutritionPlan::query()->create(['member_id' => $this->player->id, 'nutrition_plan_id' => $plan->id, 'start_date' => '2026-12-01', 'active' => true]);

        $this->me('nutrition-plan')
            ->assertOk()
            ->assertJsonPath('data.current.plan', ['id' => $plan->id, 'name' => 'Cutting', 'goal' => 'fat loss', 'calories' => 2000])
            ->assertJsonPath('data.current.meals.0.foods.0.calories', 260)
            ->assertJsonPath('data.current.totals', ['calories' => 260, 'protein' => 5.4, 'carbs' => 56, 'fat' => 0.6])
            ->assertJsonPath('data.current.start_date', '2026-12-01');
    }

    #[Test]
    public function workouts_are_the_players_own_only(): void
    {
        $exercise = Exercise::query()->create(['name' => 'Squat', 'primary_muscle' => 'legs']);
        $item = ['id' => 7, 'exercise' => ['id' => $exercise->id, 'name' => 'Squat', 'primary_muscle' => 'legs', 'equipment' => null],
            'sort_order' => 1, 'sets' => 3, 'reps' => '5', 'rest_seconds' => null, 'notes' => null];
        $mine = WorkoutSession::query()->create(['member_id' => $this->player->id, 'date' => '2026-12-10', 'program_name' => 'P', 'day_name' => 'A', 'exercises' => [$item], 'coach_note' => 'Good']);
        Performance::query()->create(['workout_session_id' => $mine->id, 'training_day_exercise_id' => 7, 'exercise_id' => $exercise->id, 'set_number' => 1, 'actual_reps' => 5, 'actual_weight' => 100]);
        $theirs = WorkoutSession::query()->create(['member_id' => Member::factory()->create()->id, 'date' => '2026-12-10', 'program_name' => 'P', 'day_name' => 'A', 'exercises' => []]);

        $this->me('workout-sessions')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.sets_count', 1);
        $this->me("workout-sessions/{$mine->id}")->assertOk()->assertJsonPath('data.coach_note', 'Good')->assertJsonCount(1, 'data.sets');
        $this->assertApiError($this->me("workout-sessions/{$theirs->id}"), 403, 'forbidden');

        $this->me("exercises/{$exercise->id}/progress")
            ->assertOk()
            ->assertJsonPath('data.best', ['actual_weight' => 100, 'actual_reps' => 5, 'date' => '2026-12-10']);
    }

    #[Test]
    public function photos_and_appointments(): void
    {
        Appointment::query()->create(['member_id' => $this->player->id, 'trainer_id' => $this->coach->id, 'date' => '2026-12-22', 'time' => '17:00:00', 'type' => 'assessment', 'status' => 'scheduled']);
        Appointment::query()->create(['member_id' => $this->player->id, 'trainer_id' => $this->coach->id, 'date' => '2026-12-10', 'time' => '17:00:00', 'type' => 'follow_up', 'status' => 'completed']);
        Appointment::query()->create(['member_id' => Member::factory()->create()->id, 'trainer_id' => $this->coach->id, 'date' => '2026-12-22', 'time' => '18:00:00', 'type' => 'assessment', 'status' => 'scheduled']);

        $this->me('appointments')->assertJsonPath('meta.total', 2);
        $this->me('appointments?status=completed')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.type', 'follow_up');
        $this->me('photos')->assertOk()->assertExactJson(['data' => []]);
    }
}
