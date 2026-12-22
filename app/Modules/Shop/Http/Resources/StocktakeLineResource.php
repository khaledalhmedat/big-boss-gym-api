<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\StocktakeLine;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin StocktakeLine */
class StocktakeLineResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'variant' => ['id' => $this->variant->id, 'label' => $this->variant->label(), 'sku' => $this->variant->sku],
            'system_qty' => $this->system_qty,
            'counted' => $this->counted,
            'diff' => $this->diff(),
            'reason' => $this->reason,
        ];
    }
}
