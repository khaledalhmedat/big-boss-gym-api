<?php

namespace App\Modules\Shop\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;

/** PUT /shop/stocktakes/{id}/lines/{variant_id} */
class CountLineRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'counted' => ['required', 'integer', 'min:0'],
        ];
    }
}
