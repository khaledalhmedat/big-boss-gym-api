<?php

namespace App\Modules\Gym\Http\Requests\Training;

use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /players/{id}/training-programs. Inactive programs cannot be assigned. request_id must be this player's pending training request. */
class AssignProgramRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            // A club program, or one this player built for themselves (never another player's).
            'training_program_id' => ['required', 'integer', Rule::exists('training_programs', 'id')
                ->where('active', true)
                ->where(fn ($q) => $q->whereNull('owner_member_id')->orWhere('owner_member_id', (int) $this->route('player')))],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'request_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
