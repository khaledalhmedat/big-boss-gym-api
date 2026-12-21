<?php

namespace App\Modules\Gym\Http\Requests\ProgramRequests;

use App\Support\Http\Requests\ApiFormRequest;

/** POST /program-requests/{id}/reject — an empty reason gives 422 reason_required (checked in the service). */
class RejectProgramRequestRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
