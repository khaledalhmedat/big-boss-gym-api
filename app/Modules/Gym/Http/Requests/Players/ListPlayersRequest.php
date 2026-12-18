<?php

namespace App\Modules\Gym\Http\Requests\Players;

use App\Modules\Gym\Enums\MemberAccountStatus;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** GET /players?q=&coach_id=&account_status=&page=&per_page= */
class ListPlayersRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'coach_id' => ['nullable', 'integer', 'min:1'],
            'account_status' => ['nullable', Rule::enum(MemberAccountStatus::class)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
