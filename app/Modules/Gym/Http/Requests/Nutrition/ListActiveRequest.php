<?php

namespace App\Modules\Gym\Http\Requests\Nutrition;

use App\Support\Http\Requests\ApiFormRequest;

/** GET /foods and GET /nutrition-plans: ?q=&active=&page= */
class ListActiveRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'active' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
