<?php

namespace App\Modules\Gym\Http\Requests\Nutrition;

use App\Support\Http\Requests\ApiFormRequest;

/** POST /nutrition-plans/{id}/meals and PUT /nutrition-meals/{id} */
class SaveMealRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:100'],
        ];
    }
}
