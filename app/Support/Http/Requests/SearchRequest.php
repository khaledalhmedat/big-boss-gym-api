<?php

namespace App\Support\Http\Requests;

/** For list endpoints that take ?q=&page=&per_page=. */
class SearchRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
