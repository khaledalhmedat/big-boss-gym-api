<?php

namespace App\Modules\Gym\Http\Requests\Progress;

use App\Support\Http\Requests\ApiFormRequest;

/** GET /measurements?q=&page= */
class ListMeasurementsRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
