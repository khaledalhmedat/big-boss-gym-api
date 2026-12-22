<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\Order;
use App\Modules\Shop\Models\OrderHistory;
use App\Modules\Shop\Models\OrderLine;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "order". lines[] and history[] only on the single-order endpoints
 * (when they are loaded). address is the snapshot taken at checkout, or null for pickup.
 *
 * @mixin Order
 */
class OrderResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'no' => $this->no,
            'status' => $this->status->value,
            'delivery_method' => $this->delivery_method->value,
            'payment_method' => $this->payment_method->value,
            'address' => $this->address,
            'currency' => $this->currency->value,
            'rate' => $this->rate,
            'total' => $this->total,
            'note' => $this->note,
            $this->mergeWhen($this->relationLoaded('lines'), fn () => [
                'lines' => $this->lines->map(fn (OrderLine $line) => [
                    'id' => $line->id,
                    'variant' => [
                        'id' => $line->variant->id,
                        'label' => $line->variant->label(),
                        'sku' => $line->variant->sku,
                        'image_url' => $line->variant->product->imageUrl(),
                    ],
                    'qty' => $line->qty,
                    'unit_price' => $line->unit_price,
                    'line_total' => $line->line_total,
                ])->values(),
            ]),
            $this->mergeWhen($this->relationLoaded('history'), fn () => [
                'history' => $this->history->map(fn (OrderHistory $row) => [
                    'status' => $row->status->value,
                    'note' => $row->note,
                    'created_at' => $this->datetime($row->created_at),
                ])->values(),
            ]),
            'created_at' => $this->datetime($this->created_at),
        ];
    }
}
