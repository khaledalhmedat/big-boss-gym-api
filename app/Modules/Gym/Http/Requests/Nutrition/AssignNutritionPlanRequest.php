<?php

namespace App\Modules\Gym\Http\Requests\Nutrition;

use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /players/{id}/nutrition-plans. Inactive plans cannot be assigned. request_id must be this player's pending nutrition request. */
class AssignNutritionPlanRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'nutrition_plan_id' => ['required', 'integer', Rule::exists('nutrition_plans', 'id')->where('active', true)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'request_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
