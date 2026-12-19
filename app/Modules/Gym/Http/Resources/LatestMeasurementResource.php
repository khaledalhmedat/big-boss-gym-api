<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Member;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * GET /measurements: a player's latest measurement, with player { id, name }.
 *
 * @mixin Member
 */
class LatestMeasurementResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return ['player' => ['id' => $this->id, 'name' => $this->name]]
            + (new MeasurementResource($this->latestMeasurement))->toArray($request);
    }
}
