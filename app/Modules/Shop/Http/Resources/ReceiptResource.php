<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\Receipt;
use App\Modules\Shop\Models\ReceiptLine;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin Receipt */
class ReceiptResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'no' => $this->no,
            'purchase_no' => $this->purchase->no,
            'supplier' => ['id' => $this->supplier->id, 'name' => $this->supplier->name],
            'date' => $this->date($this->date),
            'note' => $this->note,
            'lines' => $this->lines->map(fn (ReceiptLine $line) => [
                'variant' => ['id' => $line->variant->id, 'label' => $line->variant->label(), 'sku' => $line->variant->sku],
                'qty' => $line->qty,
            ])->values(),
        ];
    }
}
