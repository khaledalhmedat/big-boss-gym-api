<?php

namespace App\Modules\Gym\Http\Requests\Nutrition;

use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /nutrition-meals/{id}/foods (food_id + quantity) and PATCH /nutrition-meal-foods/{id} (quantity). */
class SaveMealFoodRequest extends ApiFormRequest
{
    public function rules(): array
    {
        $rules = [
            'quantity' => ['required', 'numeric', 'gt:0', 'max:10000', 'decimal:0,2'],
        ];

        if ($this->isMethod('post')) {
            // Inactive foods cannot be picked.
            $rules['food_id'] = ['required', 'integer', Rule::exists('foods', 'id')->where('active', true)];
        }

        return $rules;
    }
}
