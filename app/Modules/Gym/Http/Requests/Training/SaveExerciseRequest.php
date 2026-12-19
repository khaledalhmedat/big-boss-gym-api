<?php

namespace App\Modules\Gym\Http\Requests\Training;

use App\Support\Http\Requests\ApiFormRequest;

/** POST /exercises and PUT /exercises/{id}. Muscles, type and equipment are fixed English keys that the app translates. */
class SaveExerciseRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'primary_muscle' => ['required', 'string', 'max:50'],
            'secondary_muscles' => ['nullable', 'array', 'max:10'],
            'secondary_muscles.*' => ['string', 'max:50', 'distinct'],
            'type' => ['nullable', 'string', 'max:50'],
            'equipment' => ['nullable', 'string', 'max:50'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
