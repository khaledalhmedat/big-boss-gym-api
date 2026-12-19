<?php

namespace App\Support\Http\Requests;

/** For list endpoints whose only input is ?page=&per_page=. */
class PageRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
