<?php

namespace App\Modules\Gym\Http\Requests\ProgramRequests;

use App\Modules\Gym\Enums\ProgramRequestStatus;
use App\Modules\Gym\Enums\ProgramRequestType;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** GET /program-requests?status=&type=&player_id=&page= */
class ListProgramRequestsRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(ProgramRequestStatus::class)],
            'type' => ['nullable', Rule::enum(ProgramRequestType::class)],
            'player_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
