<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\Sale;
use App\Modules\Shop\Models\SaleLine;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "sale"; lines[] and returns[] on the single-sale endpoints.
 *
 * @mixin Sale
 */
class SaleResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'no' => $this->no,
            'sold_at' => $this->datetime($this->sold_at),
            'currency' => $this->currency->value,
            'rate' => $this->rate,
            'total' => $this->total,
            'method' => $this->method->value,
            'note' => $this->note,
            'status' => $this->status->value,
            'order_id' => $this->order_id,
            'cashier' => $this->cashier ? ['id' => $this->cashier->id, 'name' => $this->cashier->name] : null,
            $this->mergeWhen($this->relationLoaded('lines'), fn () => [
                'lines' => $this->lines->map(fn (SaleLine $line) => [
                    'id' => $line->id,
                    'variant' => ['id' => $line->variant->id, 'label' => $line->variant->label(), 'sku' => $line->variant->sku],
                    'qty' => $line->qty,
                    'unit_price' => $line->unit_price,
                    'returned_qty' => $line->returned_qty,
                ])->values(),
                'returns' => SaleReturnResource::collection($this->returns)->resolve($request),
            ]),
        ];
    }
}
