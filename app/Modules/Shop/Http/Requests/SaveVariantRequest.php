<?php

namespace App\Modules\Shop\Http\Requests;

use App\Modules\Shop\Enums\Currency;
use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Money;
use Illuminate\Validation\Rule;

/** POST /shop/products/{id}/variants and PUT /shop/variants/{id}. A used SKU → 422 duplicate_sku. */
class SaveVariantRequest extends ApiFormRequest
{
    public function rules(): array
    {
        $variantId = $this->route('variant');

        return [
            'sku' => ['required', 'string', 'max:64', 'regex:/^\S+$/'],
            'barcodes' => ['nullable', 'array', 'max:10'],
            'barcodes.*' => [
                'string', 'max:64', 'distinct',
                Rule::unique('shop_variant_barcodes', 'code')->when($variantId, fn ($rule) => $rule->where(fn ($q) => $q->where('variant_id', '!=', (int) $variantId))),
            ],
            'size' => ['nullable', 'string', 'max:50'],
            'weight' => ['nullable', 'string', 'max:50'],
            'flavor' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:50'],
            'price' => ['required', Money::RULE],
            'price_currency' => ['required', Rule::enum(Currency::class)],
        ];
    }
}
