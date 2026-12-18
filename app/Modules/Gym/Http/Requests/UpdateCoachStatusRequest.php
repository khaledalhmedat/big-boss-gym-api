<?php

namespace App\Modules\Gym\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;

/** PATCH /coaches/{id}/status */
class UpdateCoachStatusRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:active,disabled'],
        ];
    }
}
