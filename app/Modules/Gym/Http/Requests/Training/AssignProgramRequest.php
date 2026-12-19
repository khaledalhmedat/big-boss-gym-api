<?php

namespace App\Modules\Gym\Http\Requests\Training;

use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /players/{id}/training-programs. Inactive programs cannot be assigned. request_id is checked against program requests once F11 exists. */
class AssignProgramRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'training_program_id' => ['required', 'integer', Rule::exists('training_programs', 'id')->where('active', true)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'request_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
