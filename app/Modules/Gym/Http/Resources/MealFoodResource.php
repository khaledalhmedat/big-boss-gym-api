<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\NutritionMealFood;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "meal_food": values = food value × quantity, calculated (not stored).
 *
 * @mixin NutritionMealFood
 */
class MealFoodResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'food' => ['id' => $this->food->id, 'name' => $this->food->name, 'unit' => $this->food->unit],
            'quantity' => (float) $this->quantity,
            ...$this->values(),
        ];
    }
}
