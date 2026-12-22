<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\Purchase;
use App\Modules\Shop\Models\PurchaseLine;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "purchase". lines[] and receipts[] only on GET /shop/purchases/{id}.
 *
 * @mixin Purchase
 */
class PurchaseResource extends ApiResource
{
    public bool $withDetails = false;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'no' => $this->no,
            'supplier' => ['id' => $this->supplier->id, 'name' => $this->supplier->name],
            'date' => $this->date($this->date),
            'currency' => $this->currency->value,
            'rate' => $this->rate,
            'supplier_ref' => $this->supplier_ref,
            'note' => $this->note,
            'total' => $this->total(),
            'status' => $this->status->value,
            $this->mergeWhen($this->withDetails, fn () => [
                'lines' => $this->lines->map(fn (PurchaseLine $line) => [
                    'id' => $line->id,
                    'variant' => ['id' => $line->variant->id, 'label' => $line->variant->label(), 'sku' => $line->variant->sku],
                    'qty' => $line->qty,
                    'received_qty' => $line->received_qty,
                    'unit_cost' => $line->unit_cost,
                ])->values(),
                'receipts' => ReceiptResource::collection($this->receipts)->resolve($request),
            ]),
        ];
    }

    public function withDetails(): static
    {
        $this->withDetails = true;

        return $this;
    }
}
