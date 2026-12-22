<?php

namespace App\Modules\Gym\Http\Requests\Me;

use App\Modules\Gym\Enums\AppointmentStatus;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** Query of the player's /me lists: page, and month / status / from / to where they apply. */
class MeListRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', Rule::enum(AppointmentStatus::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
