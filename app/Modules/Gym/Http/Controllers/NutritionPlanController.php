<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\Nutrition\ListActiveRequest;
use App\Modules\Gym\Http\Requests\Nutrition\SaveMealFoodRequest;
use App\Modules\Gym\Http\Requests\Nutrition\SaveMealRequest;
use App\Modules\Gym\Http\Requests\Nutrition\SaveNutritionPlanRequest;
use App\Modules\Gym\Http\Requests\Training\ActiveRequest;
use App\Modules\Gym\Http\Requests\Training\MoveRequest;
use App\Modules\Gym\Http\Resources\MealFoodResource;
use App\Modules\Gym\Http\Resources\MealResource;
use App\Modules\Gym\Http\Resources\NutritionPlanResource;
use App\Modules\Gym\Models\NutritionMealFood;
use App\Modules\Gym\Repositories\NutritionPlanRepository;
use App\Modules\Gym\Services\NutritionPlanService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** F10 — nutrition plans, their meals and each meal's foods (admins and coaches). */
class NutritionPlanController
{
    public function __construct(
        private readonly NutritionPlanService $service,
        private readonly NutritionPlanRepository $plans,
    ) {}

    // ---- Plans --------------------------------------------------------------

    public function index(ListActiveRequest $request): AnonymousResourceCollection
    {
        return NutritionPlanResource::collection($this->plans->paginate(
            $request->validated('q'),
            $request->validated('active'),
            $request->perPage(),
            $request->page(),
        ));
    }

    public function store(SaveNutritionPlanRequest $request): JsonResponse
    {
        return (new NutritionPlanResource($this->plans->create($request->validated())))->response()->setStatusCode(201);
    }

    /** The plan with meals[] (each with foods[] and totals) and the plan's totals. */
    public function show(int $plan): NutritionPlanResource
    {
        return new NutritionPlanResource($this->plans->findWithMealsOrFail($plan));
    }

    public function update(SaveNutritionPlanRequest $request, int $plan): NutritionPlanResource
    {
        // PUT replaces the plan: optional fields left out become empty.
        $data = $request->validated() + ['goal' => null, 'calories' => null];

        return new NutritionPlanResource($this->plans->update($this->plans->findOrFail($plan), $data));
    }

    public function setActive(ActiveRequest $request, int $plan): NutritionPlanResource
    {
        return new NutritionPlanResource($this->plans->update($this->plans->findOrFail($plan), ['active' => $request->boolean('active')]));
    }

    // ---- Meals --------------------------------------------------------------

    public function storeMeal(SaveMealRequest $request, int $plan): JsonResponse
    {
        $meal = $this->service->addMeal($this->plans->findOrFail($plan), $request->validated('name'));

        return (new MealResource($meal))->response()->setStatusCode(201);
    }

    public function updateMeal(SaveMealRequest $request, int $meal): MealResource
    {
        return new MealResource($this->plans->updateMeal($this->plans->findMealOrFail($meal), $request->validated()));
    }

    public function destroyMeal(int $meal): Response
    {
        $this->service->deleteMeal($this->plans->findMealOrFail($meal));

        return response()->noContent();
    }

    /** Returns the plan's meals in their new order. */
    public function moveMeal(MoveRequest $request, int $meal): AnonymousResourceCollection
    {
        return MealResource::collection($this->service->moveMeal($this->plans->findMealOrFail($meal), $request->validated('direction')));
    }

    // ---- Foods of a meal ----------------------------------------------------

    /** The meal_food plus `totals` = the meal's new totals. */
    public function storeMealFood(SaveMealFoodRequest $request, int $meal): JsonResponse
    {
        [$item, $totals] = $this->service->addFood(
            $this->plans->findMealOrFail($meal),
            (int) $request->validated('food_id'),
            Money::of($request->validated('quantity')),
        );

        return $this->mealFoodResponse($request, $item, $totals, 201);
    }

    public function updateMealFood(SaveMealFoodRequest $request, int $item): JsonResponse
    {
        [$updated, $totals] = $this->service->changeQuantity(
            $this->plans->findMealFoodOrFail($item),
            Money::of($request->validated('quantity')),
        );

        return $this->mealFoodResponse($request, $updated, $totals, 200);
    }

    public function destroyMealFood(int $item): Response
    {
        $this->plans->deleteMealFood($this->plans->findMealFoodOrFail($item));

        return response()->noContent();
    }

    private function mealFoodResponse(Request $request, NutritionMealFood $item, array $totals, int $status): JsonResponse
    {
        return response()->json(['data' => (new MealFoodResource($item))->toArray($request) + ['totals' => $totals]], $status);
    }
}
