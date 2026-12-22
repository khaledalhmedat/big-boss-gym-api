<?php

namespace App\Modules\Shop\Http\Requests;

use App\Support\Http\Requests\ApiFormRequest;

/** POST /shop/stocktakes/{id}/post — optional reasons[] for the differences. */
class PostStocktakeRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'reasons' => ['nullable', 'array'],
            'reasons.*.variant_id' => ['required', 'integer'],
            'reasons.*.reason' => ['required', 'string', 'max:500'],
        ];
    }

    /** @return array<int, string> variant_id => reason */
    public function reasonsByVariant(): array
    {
        return collect($this->validated('reasons') ?? [])->mapWithKeys(fn ($r) => [(int) $r['variant_id'] => $r['reason']])->all();
    }
}
