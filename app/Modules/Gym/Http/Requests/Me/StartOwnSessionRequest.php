<?php

namespace App\Modules\Gym\Http\Requests\Me;

use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /me/workout-sessions — the player comes from the token. */
class StartOwnSessionRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'training_program_id' => ['required', 'integer', Rule::exists('training_programs', 'id')],
            'training_program_day_id' => ['required', 'integer', Rule::exists('training_program_days', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
