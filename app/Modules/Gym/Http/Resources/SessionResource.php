<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\WorkoutSession;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "session": exercises[] is the copy of the day's exercises, sets[] the
 * recorded sets.
 *
 * @mixin WorkoutSession
 */
class SessionResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'player_id' => $this->member_id,
            'date' => $this->date($this->date),
            'program_name' => $this->program_name,
            'day_name' => $this->day_name,
            'coach_note' => $this->coach_note,
            'player_note' => $this->player_note,
            'exercises' => $this->exercises,
            'sets' => PerformanceResource::collection($this->performances),
        ];
    }
}
