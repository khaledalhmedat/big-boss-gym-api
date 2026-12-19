<?php

namespace App\Modules\Gym\Http\Requests\Training;

use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /training-days/{id}/exercises (all fields) and PATCH /training-day-exercises/{id} (no exercise_id). */
class SaveDayExerciseRequest extends ApiFormRequest
{
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        $rules = [
            'sets' => [$creating ? 'required' : 'sometimes', 'integer', 'min:1', 'max:50'],
            'reps' => [$creating ? 'required' : 'sometimes', 'string', 'max:20'],
            'rest_seconds' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];

        if ($creating) {
            // Inactive exercises cannot be picked.
            $rules['exercise_id'] = ['required', 'integer', Rule::exists('exercises', 'id')->where('active', true)];
        }

        return $rules;
    }

    /** reps may come as a number (10) or as text ("8-12"). */
    protected function prepareForValidation(): void
    {
        if (is_int($this->input('reps'))) {
            $this->merge(['reps' => (string) $this->input('reps')]);
        }
    }
}
