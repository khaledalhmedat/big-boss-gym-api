<?php

namespace App\Modules\Shop\Http\Requests;

use App\Modules\Shop\Enums\StocktakeStatus;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** GET /shop/stocktakes?status=&page= */
class StocktakeListRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(StocktakeStatus::class)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
