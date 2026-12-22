<?php

namespace App\Modules\Shop\Http\Requests;

use App\Modules\Shop\Enums\Currency;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /shop/suppliers/{id}/opening — amount is signed: + we owe them, − they owe us. */
class OpeningBalanceRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'currency' => ['required', Rule::enum(Currency::class)],
            'amount' => ['required', 'regex:/^-?\d{1,12}(\.\d{1,2})?$/'],
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
