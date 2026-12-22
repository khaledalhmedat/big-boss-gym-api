<?php

namespace App\Support\Http\Requests;

/** PATCH .../active with { active: true|false } */
class ActiveRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'active' => ['required', 'boolean'],
        ];
    }
}
