<?php

namespace App\Modules\Gym\Http\Requests\Players;

use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Http\Requests\Concerns\NormalizesPhone;
use Illuminate\Validation\Rule;

/** Body of POST /players and PUT /players/{id}. join_date is used on create only. */
class SavePlayerRequest extends ApiFormRequest
{
    use NormalizesPhone;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => $this->phoneRules(),
            // Optional; must be a coach who is not disabled.
            'coach_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('role', 'coach')->whereNot('status', 'disabled'),
            ],
            'join_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
