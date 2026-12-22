<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\SaleReturn;
use App\Modules\Shop\Models\SaleReturnLine;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin SaleReturn */
class SaleReturnResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'no' => $this->no,
            'sale_no' => $this->sale->no,
            'reason' => $this->reason,
            'currency' => $this->currency->value,
            'refund_total' => $this->refund_total,
            'created_at' => $this->datetime($this->created_at),
            'lines' => $this->lines->map(fn (SaleReturnLine $line) => [
                'variant' => ['id' => $line->variant->id, 'label' => $line->variant->label(), 'sku' => $line->variant->sku],
                'qty' => $line->qty,
                'condition' => $line->condition->value,
            ])->values(),
        ];
    }
}
