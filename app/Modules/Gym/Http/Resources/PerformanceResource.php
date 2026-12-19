<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Performance;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin Performance */
class PerformanceResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'training_day_exercise_id' => $this->training_day_exercise_id,
            'set_number' => $this->set_number,
            'actual_reps' => $this->actual_reps,
            'actual_weight' => (float) $this->actual_weight,
            'rpe' => $this->rpe === null ? null : (float) $this->rpe,
        ];
    }
}
