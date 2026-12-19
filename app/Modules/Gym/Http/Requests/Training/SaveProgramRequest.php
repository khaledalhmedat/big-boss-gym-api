<?php

namespace App\Modules\Gym\Http\Requests\Training;

use App\Modules\Gym\Enums\ProgramLevel;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /training-programs and PUT /training-programs/{id} */
class SaveProgramRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'goal' => ['nullable', 'string', 'max:100'],
            'level' => ['required', Rule::enum(ProgramLevel::class)],
            'weeks' => ['nullable', 'integer', 'min:1', 'max:104'],
        ];
    }
}
