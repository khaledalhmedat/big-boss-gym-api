<?php

namespace App\Modules\Gym\Http\Requests\Nutrition;

use App\Support\Http\Requests\ApiFormRequest;

/** POST /nutrition-plans and PUT /nutrition-plans/{id}. calories = daily target (whole number). */
class SaveNutritionPlanRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'goal' => ['nullable', 'string', 'max:100'],
            'calories' => ['nullable', 'integer', 'min:0', 'max:20000'],
        ];
    }
}
