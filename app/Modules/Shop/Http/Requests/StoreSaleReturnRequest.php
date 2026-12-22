<?php

namespace App\Modules\Shop\Http\Requests;

use App\Modules\Shop\Enums\ReturnCondition;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /shop/sales/{id}/returns — reason of 3+ characters (else 422 reason_required). */
class StoreSaleReturnRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.sale_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.qty' => ['required', 'integer', 'min:1'],
            'lines.*.condition' => ['required', Rule::enum(ReturnCondition::class)],
        ];
    }
}
