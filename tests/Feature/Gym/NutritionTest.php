<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Events\NutritionPlanAssigned;
use App\Modules\Gym\Models\Food;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\NutritionMeal;
use App\Modules\Gym\Models\NutritionPlan;
use App\Modules\Gym\Models\ProgramRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** F10 — foods, nutrition plans (meals → foods) and assigning them. */
class NutritionTest extends TestCase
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

    private function food(array $attributes = []): Food
    {
        return Food::query()->create($attributes + [
            'name' => 'Chicken breast', 'unit' => '100 g', 'calories' => 165, 'protein' => 31, 'carbs' => 0, 'fat' => 3.6,
        ]);
    }

    private function plan(array $attributes = []): NutritionPlan
    {
        return NutritionPlan::query()->create($attributes + ['name' => 'Cutting', 'goal' => 'fat loss', 'calories' => 2000]);
    }

    // ---- Foods ---------------------------------------------------------------

    #[Test]
    public function a_coach_manages_foods_with_numeric_values(): void
    {
        $id = $this->api('POST', '/foods', ['name' => 'Rice', 'unit' => '100 g', 'calories' => 130, 'protein' => 2.7, 'carbs' => 28, 'fat' => 0.3])
            ->assertCreated()
            ->assertJsonPath('data.calories', 130)
            ->assertJsonPath('data.protein', 2.7)
            ->assertJsonPath('data.active', true)
            ->json('data.id');

        $this->api('PUT', "/foods/{$id}", ['name' => 'White rice', 'unit' => '100 g', 'calories' => 130, 'protein' => 2.7, 'carbs' => 28.2, 'fat' => 0.3])
            ->assertOk()->assertJsonPath('data.carbs', 28.2);

        $this->api('PATCH', "/foods/{$id}/active", ['active' => false])->assertOk()->assertJsonPath('data.active', false);

        $this->api('GET', '/foods?active=0')->assertJsonPath('meta.total', 1);
        $this->api('GET', '/foods?q=white')->assertJsonPath('data.0.name', 'White rice');

        $this->assertApiError($this->api('POST', '/foods', ['name' => 'Bad', 'unit' => 'g', 'calories' => -1, 'protein' => 0, 'carbs' => 0, 'fat' => 0]), 422, 'validation_failed')
            ->assertJsonValidationErrors(['calories']);
    }

    // ---- Plans, meals, foods of a meal ---------------------------------------

    #[Test]
    public function meal_values_are_food_values_times_quantity_and_totals_add_up(): void
    {
        $chicken = $this->food();
        $rice = $this->food(['name' => 'Rice', 'calories' => 130, 'protein' => 2.7, 'carbs' => 28, 'fat' => 0.3]);

        $planId = $this->api('POST', '/nutrition-plans', ['name' => 'Cutting', 'goal' => 'fat loss', 'calories' => 2000])
            ->assertCreated()->assertJsonPath('data.meals_count', 0)->json('data.id');

        $lunch = $this->api('POST', "/nutrition-plans/{$planId}/meals", ['name' => 'Lunch'])
            ->assertCreated()
            ->assertJsonPath('data.sort_order', 1)
            ->assertJsonPath('data.foods', [])
            ->assertJsonPath('data.totals', ['calories' => 0, 'protein' => 0, 'carbs' => 0, 'fat' => 0])
            ->json('data.id');

        // 1.5 × 100 g chicken; the response carries the meal's new totals.
        $line = $this->api('POST', "/nutrition-meals/{$lunch}/foods", ['food_id' => $chicken->id, 'quantity' => 1.5])
            ->assertCreated()
            ->assertJsonPath('data.food', ['id' => $chicken->id, 'name' => 'Chicken breast', 'unit' => '100 g'])
            ->assertJsonPath('data.quantity', 1.5)
            ->assertJsonPath('data.calories', 247.5)
            ->assertJsonPath('data.protein', 46.5)
            ->assertJsonPath('data.fat', 5.4)
            ->assertJsonPath('data.totals', ['calories' => 247.5, 'protein' => 46.5, 'carbs' => 0, 'fat' => 5.4])
            ->json('data.id');

        $this->api('POST', "/nutrition-meals/{$lunch}/foods", ['food_id' => $rice->id, 'quantity' => 2])
            ->assertJsonPath('data.totals', ['calories' => 507.5, 'protein' => 51.9, 'carbs' => 56, 'fat' => 6]);

        $this->api('PATCH', "/nutrition-meal-foods/{$line}", ['quantity' => 1])
            ->assertOk()
            ->assertJsonPath('data.calories', 165)
            ->assertJsonPath('data.totals.calories', 425);

        $dinner = $this->api('POST', "/nutrition-plans/{$planId}/meals", ['name' => 'Dinner'])->json('data.id');
        $this->api('POST', "/nutrition-meals/{$dinner}/foods", ['food_id' => $chicken->id, 'quantity' => 2]);

        $this->api('GET', "/nutrition-plans/{$planId}")
            ->assertOk()
            ->assertJsonPath('data.meals_count', 2)
            ->assertJsonPath('data.meals.0.name', 'Lunch')
            ->assertJsonPath('data.meals.0.totals.calories', 425)
            ->assertJsonPath('data.meals.1.totals.calories', 330)
            ->assertJsonPath('data.totals.calories', 755);

        // Totals are not stored: a food's new value shows up straight away.
        $chicken->update(['calories' => 200]);
        $this->api('GET', "/nutrition-plans/{$planId}")->assertJsonPath('data.totals.calories', 860);

        $this->api('DELETE', "/nutrition-meal-foods/{$line}")->assertNoContent();
        $this->api('GET', "/nutrition-plans/{$planId}")->assertJsonPath('data.meals.0.foods.0.food.name', 'Rice');
    }

    #[Test]
    public function meals_move_and_close_gaps_when_deleted(): void
    {
        $plan = $this->plan();
        $ids = collect(['Breakfast', 'Lunch', 'Dinner'])->map(fn ($name) => $this->api('POST', "/nutrition-plans/{$plan->id}/meals", ['name' => $name])->json('data.id'));

        $this->api('POST', "/nutrition-meals/{$ids[2]}/move", ['direction' => 'up'])
            ->assertOk()
            ->assertJsonPath('data.1.name', 'Dinner')
            ->assertJsonPath('data.2.name', 'Lunch');

        $this->api('PUT', "/nutrition-meals/{$ids[0]}", ['name' => 'Early breakfast'])->assertJsonPath('data.name', 'Early breakfast');
        $this->api('DELETE', "/nutrition-meals/{$ids[0]}")->assertNoContent();

        $this->assertSame([1, 2], NutritionMeal::query()->where('nutrition_plan_id', $plan->id)->orderBy('sort_order')->pluck('sort_order')->all());
    }

    #[Test]
    public function quantity_must_be_positive_and_the_food_active(): void
    {
        $meal = NutritionMeal::query()->create(['nutrition_plan_id' => $this->plan()->id, 'name' => 'Lunch', 'sort_order' => 1]);
        $inactive = $this->food(['active' => false]);

        $this->assertApiError($this->api('POST', "/nutrition-meals/{$meal->id}/foods", ['food_id' => $inactive->id, 'quantity' => 0]), 422, 'validation_failed')
            ->assertJsonValidationErrors(['food_id', 'quantity']);
    }

    #[Test]
    public function plans_are_listed_and_updated(): void
    {
        $plan = $this->plan();
        $this->plan(['name' => 'Bulking', 'active' => false]);

        $this->api('GET', '/nutrition-plans')->assertJsonPath('meta.total', 2);
        $this->api('GET', '/nutrition-plans?active=1')->assertJsonPath('data.0.name', 'Cutting');

        $this->api('PUT', "/nutrition-plans/{$plan->id}", ['name' => 'Cutting v2'])
            ->assertOk()
            ->assertJsonPath('data.goal', null)
            ->assertJsonPath('data.calories', null);

        $this->api('PATCH', "/nutrition-plans/{$plan->id}/active", ['active' => false])->assertJsonPath('data.active', false);
    }

    // ---- Assignments ---------------------------------------------------------

    #[Test]
    public function a_new_plan_closes_the_previous_and_fulfils_the_request(): void
    {
        Event::fake([NutritionPlanAssigned::class]);
        $player = Member::factory()->create(['name' => 'Omar']);
        $first = $this->plan();
        $second = $this->plan(['name' => 'Maintenance', 'calories' => 2500]);
        $request = ProgramRequest::query()->create(['member_id' => $player->id, 'type' => 'nutrition', 'status' => 'pending']);

        $firstId = $this->api('POST', "/players/{$player->id}/nutrition-plans", ['nutrition_plan_id' => $first->id, 'start_date' => '2026-11-01'])
            ->assertCreated()
            ->assertJsonPath('data.plan', ['id' => $first->id, 'name' => 'Cutting', 'calories' => 2000])
            ->json('data.id');

        $this->api('POST', "/players/{$player->id}/nutrition-plans", [
            'nutrition_plan_id' => $second->id, 'start_date' => '2026-12-01', 'request_id' => $request->id,
        ])->assertCreated();

        $this->api('GET', "/players/{$player->id}/nutrition-plans")
            ->assertJsonPath('data.current.plan.name', 'Maintenance')
            ->assertJsonPath('data.history.0.id', $firstId)
            ->assertJsonPath('data.history.0.end_date', '2026-12-01')
            ->assertJsonPath('data.history.0.active', false);

        $this->assertSame('fulfilled', $request->refresh()->status->value);
        Event::assertDispatchedTimes(NutritionPlanAssigned::class, 2);

        // Overview: every player, with the current plan flattened (id = plan id).
        Member::factory()->create(['name' => 'Zaid']);
        $this->api('GET', '/member-nutrition')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.player', ['id' => $player->id, 'name' => 'Omar'])
            ->assertJsonPath('data.0.current_plan', ['id' => $second->id, 'name' => 'Maintenance', 'calories' => 2500, 'start_date' => '2026-12-01'])
            ->assertJsonPath('data.1.current_plan', null);
    }

    #[Test]
    public function inactive_plans_and_foreign_requests_are_refused(): void
    {
        $player = Member::factory()->create();
        $training = ProgramRequest::query()->create(['member_id' => $player->id, 'type' => 'training', 'status' => 'pending']);

        $this->assertApiError(
            $this->api('POST', "/players/{$player->id}/nutrition-plans", ['nutrition_plan_id' => $this->plan(['active' => false])->id, 'start_date' => '2026-12-01']),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['nutrition_plan_id']);

        $this->assertApiError(
            $this->api('POST', "/players/{$player->id}/nutrition-plans", ['nutrition_plan_id' => $this->plan()->id, 'start_date' => '2026-12-01', 'request_id' => $training->id]),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['request_id']);

        $this->assertSame('pending', $training->refresh()->status->value);
    }

    #[Test]
    public function an_assignment_can_be_ended(): void
    {
        $player = Member::factory()->create();
        $id = $this->api('POST', "/players/{$player->id}/nutrition-plans", ['nutrition_plan_id' => $this->plan()->id, 'start_date' => '2026-12-01'])->json('data.id');

        $this->api('PATCH', "/member-nutrition-plans/{$id}", ['end_date' => '2026-12-31', 'active' => false])
            ->assertOk()
            ->assertJsonPath('data.end_date', '2026-12-31')
            ->assertJsonPath('data.active', false);

        $this->api('GET', "/players/{$player->id}/nutrition-plans")->assertJsonPath('data.current', null);
    }

    #[Test]
    public function players_cannot_use_nutrition_endpoints(): void
    {
        $as = $this->actingWithToken(User::factory()->player()->create());

        $this->assertApiError($as->getJson(self::API.'/foods'), 403, 'forbidden');
        $this->assertApiError($as->getJson(self::API.'/member-nutrition'), 403, 'forbidden');
    }
}
