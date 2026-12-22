<?php

namespace App\Modules\Shop\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Money;

/** PUT /shop/settings — default_rate = SYP per 1 USD, more than 0. */
class SaveSettingsRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'shop_name' => ['required', 'string', 'max:100'],
            'default_rate' => ['required', Money::RULE, 'not_regex:/^0+(\.0+)?$/'],
        ];
    }
}
