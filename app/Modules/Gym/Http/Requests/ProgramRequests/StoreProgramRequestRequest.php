<?php

namespace App\Modules\Gym\Http\Requests\ProgramRequests;

use App\Modules\Gym\Enums\ProgramRequestType;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /program-requests (player) */
class StoreProgramRequestRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(ProgramRequestType::class)],
            'goal' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
