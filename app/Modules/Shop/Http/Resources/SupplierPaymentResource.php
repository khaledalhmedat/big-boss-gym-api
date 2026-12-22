<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\SupplierPayment;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin SupplierPayment */
class SupplierPaymentResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'no' => $this->no,
            'supplier' => ['id' => $this->supplier->id, 'name' => $this->supplier->name],
            'date' => $this->date($this->date),
            'pay_currency' => $this->pay_currency->value,
            'amount' => $this->amount,
            'settle_currency' => $this->settle_currency->value,
            'settled' => $this->settled,
            'rate' => $this->rate,
            'method' => $this->method->value,
            'note' => $this->note,
        ];
    }
}
