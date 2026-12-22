<?php

namespace App\Modules\Shop\Http\Requests;

use App\Modules\Gym\Enums\PaymentMethod;
use App\Modules\Shop\Enums\Currency;
use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Money;
use Illuminate\Validation\Rule;

/** POST /shop/supplier-payments — paid in pay_currency, settles debt in settle_currency at rate (SYP per USD). */
class StoreSupplierPaymentRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
            'pay_currency' => ['required', Rule::enum(Currency::class)],
            'amount' => ['required', Money::RULE, 'not_regex:/^0+(\.0+)?$/'],
            'settle_currency' => ['required', Rule::enum(Currency::class)],
            'rate' => ['nullable', Money::RULE, 'not_regex:/^0+(\.0+)?$/'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
