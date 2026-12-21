<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\NutritionMeal;
use App\Modules\Gym\Models\NutritionMealFood;
use App\Modules\Gym\Models\NutritionPlan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Nutrition plans, their meals, and the foods of each meal. */
class NutritionPlanRepository
{
    private const FOOD = 'food:id,name,unit,calories,protein,carbs,fat';

    public function paginate(?string $search, mixed $active, int $perPage, int $page): LengthAwarePaginator
    {
        return NutritionPlan::query()
            ->withCount('meals')
            ->when($search, fn (Builder $q, string $search) => $q->where('name', 'like', "%{$search}%"))
            ->when($active !== null, fn (Builder $q) => $q->where('active', (bool) $active))
            ->orderByDesc('active')
            ->orderBy('name')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findOrFail(int $id): NutritionPlan
    {
        return NutritionPlan::query()->withCount('meals')->findOrFail($id);
    }

    /** The plan with meals[] → foods[] (for the details and totals). */
    public function findWithMealsOrFail(int $id): NutritionPlan
    {
        return NutritionPlan::query()->withCount('meals')->with('meals.foods.'.self::FOOD)->findOrFail($id);
    }

    public function create(array $data): NutritionPlan
    {
        return NutritionPlan::query()->create($data)->loadCount('meals');
    }

    public function update(NutritionPlan $plan, array $data): NutritionPlan
    {
        $plan->update($data);

        return $plan->loadCount('meals');
    }

    // ---- Meals --------------------------------------------------------------

    public function findMealOrFail(int $id): NutritionMeal
    {
        return NutritionMeal::query()->findOrFail($id);
    }

    public function createMeal(array $data): NutritionMeal
    {
        return NutritionMeal::query()->create($data)->load('foods.'.self::FOOD);
    }

    public function updateMeal(NutritionMeal $meal, array $data): NutritionMeal
    {
        $meal->update($data);

        return $meal->load('foods.'.self::FOOD);
    }

    public function deleteMeal(NutritionMeal $meal): void
    {
        $meal->delete(); // its foods go with it (cascade)
    }

    public function mealsOf(int $planId): Collection
    {
        return NutritionMeal::query()
            ->where('nutrition_plan_id', $planId)
            ->with('foods.'.self::FOOD)
            ->orderBy('sort_order')
            ->get();
    }

    public function mealWithFoods(int $mealId): NutritionMeal
    {
        return NutritionMeal::query()->with('foods.'.self::FOOD)->findOrFail($mealId);
    }

    // ---- Foods of a meal ----------------------------------------------------

    public function findMealFoodOrFail(int $id): NutritionMealFood
    {
        return NutritionMealFood::query()->findOrFail($id);
    }

    public function createMealFood(array $data): NutritionMealFood
    {
        return NutritionMealFood::query()->create($data)->load(self::FOOD);
    }

    public function updateMealFood(NutritionMealFood $item, array $data): NutritionMealFood
    {
        $item->update($data);

        return $item->load(self::FOOD);
    }

    public function deleteMealFood(NutritionMealFood $item): void
    {
        $item->delete();
    }
}
