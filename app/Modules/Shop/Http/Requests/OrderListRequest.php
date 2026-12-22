<?php

namespace App\Modules\Shop\Http\Requests;

use App\Modules\Shop\Enums\OrderStatus;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** GET /orders and GET /admin/orders (q, from, to are used by the admin list only). */
class OrderListRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
