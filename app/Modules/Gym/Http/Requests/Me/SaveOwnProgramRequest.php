<?php

namespace App\Modules\Gym\Http\Requests\Me;

use App\Modules\Gym\Enums\ProgramLevel;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /me/training-programs — level defaults to beginner. */
class SaveOwnProgramRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'goal' => ['nullable', 'string', 'max:100'],
            'level' => ['nullable', Rule::enum(ProgramLevel::class)],
            'weeks' => ['required', 'integer', 'min:1', 'max:104'],
        ];
    }
}
