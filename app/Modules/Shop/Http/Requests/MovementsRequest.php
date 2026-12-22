<?php

namespace App\Modules\Shop\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;

/** GET /shop/movements?variant_id=&type=&from=&to=&page= */
class MovementsRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'variant_id' => ['nullable', 'integer', 'min:1'],
            'type' => ['nullable', 'string', 'max:30'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
