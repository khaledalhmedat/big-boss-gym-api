<?php

namespace App\Modules\Shop\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;

/** POST /shop/purchases/{id}/receive */
class ReceivePurchaseRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.purchase_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.qty' => ['required', 'integer', 'min:1'],
        ];
    }
}
