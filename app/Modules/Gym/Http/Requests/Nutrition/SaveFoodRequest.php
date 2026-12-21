<?php

namespace App\Modules\Gym\Http\Requests\Nutrition;

use App\Support\Http\Requests\ApiFormRequest;

/** POST /foods and PUT /foods/{id}. Values are for ONE unit and cannot be negative. */
class SaveFoodRequest extends ApiFormRequest
{
    public function rules(): array
    {
        $value = ['required', 'numeric', 'min:0', 'max:100000', 'decimal:0,2'];

        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'unit' => ['required', 'string', 'max:30'],
            'calories' => $value,
            'protein' => $value,
            'carbs' => $value,
            'fat' => $value,
        ];
    }
}
