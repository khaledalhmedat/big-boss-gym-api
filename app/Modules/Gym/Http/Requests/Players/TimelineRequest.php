<?php

namespace App\Modules\Gym\Http\Requests\Players;

use App\Support\Http\Requests\ApiFormRequest;

/** GET /players/{id}/timeline?page=&per_page= */
class TimelineRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
