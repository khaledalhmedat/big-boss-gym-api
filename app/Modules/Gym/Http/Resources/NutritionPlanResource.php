<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\NutritionPlan;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "nutrition_plan"; on GET /nutrition-plans/{id} also meals[] and totals.
 *
 * @mixin NutritionPlan
 */
class NutritionPlanResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'goal' => $this->goal,
            'calories' => $this->calories,
            'active' => $this->active,
            'meals_count' => (int) $this->meals_count,
            $this->mergeWhen($this->relationLoaded('meals'), fn () => [
                'meals' => MealResource::collection($this->meals),
                'totals' => $this->totals(),
            ]),
        ];
    }
}
