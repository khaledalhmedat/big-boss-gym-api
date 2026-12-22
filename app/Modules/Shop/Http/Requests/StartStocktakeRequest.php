<?php

namespace App\Modules\Shop\Http\Requests;

use App\Modules\Shop\Enums\StocktakeType;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /shop/stocktakes */
class StartStocktakeRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(StocktakeType::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
