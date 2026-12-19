<?php

namespace App\Modules\Gym\Http\Requests\Workouts;

use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /workout-sessions */
class StoreSessionRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'player_id' => ['required', 'integer', Rule::exists('members', 'id')],
            'training_program_id' => ['required', 'integer', Rule::exists('training_programs', 'id')],
            'training_program_day_id' => ['required', 'integer', Rule::exists('training_program_days', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
