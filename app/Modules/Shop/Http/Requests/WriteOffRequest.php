<?php

namespace App\Modules\Shop\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /shop/inventory/write-off — reason of 3+ characters (else 422 reason_required). */
class WriteOffRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'variant_id' => ['required', 'integer', Rule::exists('shop_variants', 'id')],
            'qty' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
