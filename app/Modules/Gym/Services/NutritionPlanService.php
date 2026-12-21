<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Models\NutritionMeal;
use App\Modules\Gym\Models\NutritionMealFood;
use App\Modules\Gym\Models\NutritionPlan;
use App\Modules\Gym\Repositories\NutritionPlanRepository;
use App\Support\Ordering;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** F10 — building nutrition plans: meals in order, foods with quantities inside each meal. */
class NutritionPlanService
{
    public function __construct(private readonly NutritionPlanRepository $plans) {}

    public function addMeal(NutritionPlan $plan, string $name): NutritionMeal
    {
        return DB::transaction(fn () => $this->plans->createMeal([
            'nutrition_plan_id' => $plan->id,
            'name' => $name,
            'sort_order' => Ordering::next(NutritionMeal::class, 'nutrition_plan_id', $plan->id),
        ]));
    }

    public function deleteMeal(NutritionMeal $meal): void
    {
        DB::transaction(function () use ($meal) {
            $this->plans->deleteMeal($meal);
            Ordering::close(NutritionMeal::class, 'nutrition_plan_id', $meal->nutrition_plan_id);
        });
    }

    /** @return Collection<int, NutritionMeal> the plan's meals in their new order */
    public function moveMeal(NutritionMeal $meal, string $direction): Collection
    {
        DB::transaction(fn () => Ordering::move($meal, 'nutrition_plan_id', $direction));

        return $this->plans->mealsOf($meal->nutrition_plan_id);
    }

    /** @return array{0: NutritionMealFood, 1: array} the food line and the meal's new totals */
    public function addFood(NutritionMeal $meal, int $foodId, string $quantity): array
    {
        $item = $this->plans->createMealFood(['nutrition_meal_id' => $meal->id, 'food_id' => $foodId, 'quantity' => $quantity]);

        return [$item, $this->plans->mealWithFoods($meal->id)->totals()];
    }

    /** @return array{0: NutritionMealFood, 1: array} the food line and the meal's new totals */
    public function changeQuantity(NutritionMealFood $item, string $quantity): array
    {
        $item = $this->plans->updateMealFood($item, ['quantity' => $quantity]);

        return [$item, $this->plans->mealWithFoods($item->nutrition_meal_id)->totals()];
    }
}
