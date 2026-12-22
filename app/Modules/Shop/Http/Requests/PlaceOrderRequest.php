<?php

namespace App\Modules\Shop\Http\Requests;

use App\Modules\Shop\Enums\Currency;
use App\Modules\Shop\Enums\DeliveryMethod;
use App\Modules\Shop\Enums\OrderPayment;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /orders — delivery needs one of the user's own addresses; payment is cash on delivery only. */
class PlaceOrderRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'currency' => ['required', Rule::enum(Currency::class)],
            'delivery_method' => ['required', Rule::enum(DeliveryMethod::class)],
            'address_id' => [
                Rule::requiredIf($this->input('delivery_method') === DeliveryMethod::Delivery->value),
                'nullable', 'integer',
                Rule::exists('addresses', 'id')->where('user_id', $this->user()->id),
            ],
            'payment_method' => ['required', Rule::enum(OrderPayment::class)],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.variant_id' => ['required', 'integer', 'distinct', Rule::exists('shop_variants', 'id')],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
