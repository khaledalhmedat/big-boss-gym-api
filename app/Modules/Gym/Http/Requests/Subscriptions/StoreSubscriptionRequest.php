<?php

namespace App\Modules\Gym\Http\Requests\Subscriptions;

use App\Modules\Gym\Enums\PaymentMethod;
use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Money;
use Illuminate\Validation\Rule;

/** POST /subscriptions, and POST /subscriptions/renew (same body without start_date). */
class StoreSubscriptionRequest extends ApiFormRequest
{
    public function rules(): array
    {
        $rules = [
            'player_id' => ['required', 'integer', Rule::exists('members', 'id')],
            // Only active plans can be sold.
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('active', true)],
            'paid_amount' => ['required', Money::RULE],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
        ];

        if (! $this->routeIs('subscriptions.renew')) {
            $rules['start_date'] = ['required', 'date_format:Y-m-d'];
        }

        return $rules;
    }
}
