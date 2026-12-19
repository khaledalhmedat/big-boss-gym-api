<?php

namespace App\Modules\Gym\Http\Requests\Subscriptions;

use App\Modules\Gym\Enums\PaymentMethod;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** GET /payments?q=&from=&to=&method=&page= (and GET /players/{id}/payments?page=) */
class ListPaymentsRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
