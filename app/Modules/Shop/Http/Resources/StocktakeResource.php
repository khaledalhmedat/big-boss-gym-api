<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\Stocktake;
use App\Modules\Shop\Models\StocktakeLine;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "stocktake"; lines[] only on GET /shop/stocktakes/{id} and the write endpoints.
 *
 * @mixin Stocktake
 */
class StocktakeResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'no' => $this->no,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'started_at' => $this->datetime($this->started_at),
            'note' => $this->note,
            'lines_count' => (int) $this->lines_count,
            'lines' => $this->whenLoaded('lines', fn () => $this->lines->map(fn (StocktakeLine $line) => StocktakeLineResource::make($line)->resolve($request))),
        ];
    }
}
