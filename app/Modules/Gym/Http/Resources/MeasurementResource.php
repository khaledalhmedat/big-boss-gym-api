<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Measurement;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "measurement" object. Values are JSON numbers (82.5), not strings.
 *
 * @mixin Measurement
 */
class MeasurementResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        $data = ['id' => $this->id, 'player_id' => $this->member_id, 'date' => $this->date($this->date)];

        foreach (Measurement::FIELDS as $field) {
            $data[$field] = $this->number($field);
        }

        return $data + ['notes' => $this->notes];
    }
}
