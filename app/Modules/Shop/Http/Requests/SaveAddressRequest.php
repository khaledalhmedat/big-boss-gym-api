<?php

namespace App\Modules\Shop\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Http\Requests\Concerns\NormalizesPhone;

/** POST /addresses and PUT /addresses/{id} (PUT sends every field). */
class SaveAddressRequest extends ApiFormRequest
{
    use NormalizesPhone;

    public function rules(): array
    {
        return [
            'label' => ['nullable', 'string', 'max:50'],
            'city' => ['required', 'string', 'max:100'],
            'address_line' => ['required', 'string', 'max:255'],
            'phone' => $this->phoneRules(),
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
