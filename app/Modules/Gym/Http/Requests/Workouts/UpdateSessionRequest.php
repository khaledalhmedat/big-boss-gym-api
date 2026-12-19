<?php

namespace App\Modules\Gym\Http\Requests\Workouts;

use App\Support\Http\Requests\ApiFormRequest;

/** PATCH /workout-sessions/{id} */
class UpdateSessionRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'coach_note' => ['present', 'nullable', 'string', 'max:2000'],
        ];
    }
}
