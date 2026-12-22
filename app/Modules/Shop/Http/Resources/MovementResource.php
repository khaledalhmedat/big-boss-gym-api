<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\StockMovement;
use App\Support\Http\Resources\ApiResource;
use App\Support\Money;
use Illuminate\Http\Request;

/** @mixin StockMovement */
class MovementResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'seq' => $this->seq,
            'variant' => ['id' => $this->variant->id, 'label' => $this->variant->label(), 'sku' => $this->variant->sku],
            'type' => $this->type->value,
            'bucket' => $this->bucket->value,
            'qty' => $this->qty,
            'unit_cost_usd' => Money::round($this->unit_cost_usd),
            'qty_after' => $this->qty_after,
            'doc_type' => $this->doc_type,
            'doc_no' => $this->doc_no,
            'note' => $this->note,
            'created_by' => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null,
            'created_at' => $this->datetime($this->created_at),
        ];
    }
}
