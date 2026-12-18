<?php

namespace App\Modules\Gym\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Http\Requests\Concerns\NormalizesPhone;

/** Body of POST /coaches and PUT /coaches/{id}. */
class SaveCoachRequest extends ApiFormRequest
{
    use NormalizesPhone;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => $this->phoneRules(),
            'specialty' => ['nullable', 'string', 'max:100'],
            'bio' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
