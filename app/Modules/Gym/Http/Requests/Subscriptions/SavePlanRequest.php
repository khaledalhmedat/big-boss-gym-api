<?php

namespace App\Modules\Gym\Http\Requests\Subscriptions;

use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Money;

/** POST /plans and PUT /plans/{id} */
class SavePlanRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'months' => ['required', 'integer', 'min:1', 'max:60'],
            'price' => ['required', Money::RULE],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
