<?php

namespace App\Modules\Gym\Http\Requests\Training;

use App\Support\Http\Requests\ApiFormRequest;

/** POST /training-programs/{id}/days and PUT /training-days/{id} */
class SaveDayRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
