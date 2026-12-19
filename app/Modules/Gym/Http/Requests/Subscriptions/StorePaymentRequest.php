<?php

namespace App\Modules\Gym\Http\Requests\Subscriptions;

use App\Modules\Gym\Enums\PaymentMethod;
use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Money;
use Illuminate\Validation\Rule;

/** POST /subscriptions/{id}/payments */
class StorePaymentRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', Money::RULE, 'not_in:0,0.0,0.00'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
        ];
    }
}
