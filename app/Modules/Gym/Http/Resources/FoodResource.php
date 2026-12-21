<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Food;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * Values are JSON numbers for ONE unit.
 *
 * @mixin Food
 */
class FoodResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'unit' => $this->unit,
            'calories' => (float) $this->calories,
            'protein' => (float) $this->protein,
            'carbs' => (float) $this->carbs,
            'fat' => (float) $this->fat,
            'active' => $this->active,
        ];
    }
}
