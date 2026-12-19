<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\WorkoutSession;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * A line of GET /players/{id}/workout-sessions.
 *
 * @mixin WorkoutSession
 */
class SessionSummaryResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date($this->date),
            'program_name' => $this->program_name,
            'day_name' => $this->day_name,
            'sets_count' => (int) $this->performances_count,
        ];
    }
}
