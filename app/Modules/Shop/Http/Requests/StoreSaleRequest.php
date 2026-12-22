<?php

namespace App\Modules\Shop\Http\Requests;

use App\Modules\Gym\Enums\PaymentMethod;
use App\Modules\Shop\Enums\Currency;
use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Money;
use Illuminate\Validation\Rule;

/** POST /shop/sales — unit_price is typed by the cashier, in the sale currency. */
class StoreSaleRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'currency' => ['required', Rule::enum(Currency::class)],
            'rate' => ['nullable', Money::RULE, 'not_regex:/^0+(\.0+)?$/'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.variant_id' => ['required', 'integer', 'distinct', Rule::exists('shop_variants', 'id')->where('active', true)],
            'lines.*.qty' => ['required', 'integer', 'min:1'],
            'lines.*.unit_price' => ['required', Money::RULE],
        ];
    }
}
