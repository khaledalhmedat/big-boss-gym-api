<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\NutritionMeal;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin NutritionMeal */
class MealResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sort_order' => $this->sort_order,
            'foods' => MealFoodResource::collection($this->foods),
            'totals' => $this->totals(),
        ];
    }
}
