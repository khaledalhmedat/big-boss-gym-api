<?php

namespace App\Modules\Gym\Http\Requests\Workouts;

use App\Support\Http\Requests\ApiFormRequest;

/** GET /players/{id}/exercises/{exercise_id}/progress?from=&to= */
class ProgressRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
