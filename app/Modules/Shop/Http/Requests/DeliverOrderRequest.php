<?php

namespace App\Modules\Shop\Http\Requests;

use App\Modules\Gym\Enums\PaymentMethod;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /admin/orders/{id}/deliver — how the customer actually paid on delivery. */
class DeliverOrderRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'method' => ['required', Rule::enum(PaymentMethod::class)],
        ];
    }
}
