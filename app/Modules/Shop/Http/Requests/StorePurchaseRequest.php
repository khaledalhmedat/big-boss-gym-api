<?php

namespace App\Modules\Shop\Http\Requests;

use App\Modules\Shop\Enums\Currency;
use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Money;
use Illuminate\Validation\Rule;

/** POST /shop/purchases — unit_cost in the purchase currency; rate defaults to the shop's default_rate. */
class StorePurchaseRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'rate' => ['nullable', Money::RULE, 'not_regex:/^0+(\.0+)?$/'],
            'supplier_ref' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.variant_id' => ['required', 'integer', 'distinct', Rule::exists('shop_variants', 'id')],
            'lines.*.qty' => ['required', 'integer', 'min:1'],
            'lines.*.unit_cost' => ['required', Money::RULE],
        ];
    }
}
