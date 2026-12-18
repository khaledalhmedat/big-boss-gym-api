<?php

namespace App\Modules\Gym\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /coaches/{id}/reassign-players */
class ReassignPlayersRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'to_coach_id' => [
                'required',
                'integer',
                // Another coach, not the same one, and not disabled.
                Rule::notIn([(int) $this->route('coach')]),
                Rule::exists('users', 'id')->where('role', 'coach')->whereNot('status', 'disabled'),
            ],
        ];
    }
}
