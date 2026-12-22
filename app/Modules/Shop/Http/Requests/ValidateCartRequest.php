<?php

namespace App\Modules\Shop\Http\Requests;

use App\Modules\Shop\Enums\Currency;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /store/cart/validate — a bad qty or an inactive item is reported per line (ok=false), not as 422. */
class ValidateCartRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'currency' => ['required', Rule::enum(Currency::class)],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.variant_id' => ['required', 'integer', 'distinct', Rule::exists('shop_variants', 'id')],
            'items.*.qty' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
