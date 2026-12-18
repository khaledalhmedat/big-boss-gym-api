<?php

namespace App\Modules\Gym\Http\Requests\Players;

use App\Modules\Gym\Enums\MemberStatus;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** PATCH /players/{id}/status */
class UpdatePlayerStatusRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(MemberStatus::class)],
        ];
    }
}
