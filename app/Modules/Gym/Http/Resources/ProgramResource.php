<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\TrainingProgram;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "program" object; days[] only on GET /training-programs/{id}.
 *
 * @mixin TrainingProgram
 */
class ProgramResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'goal' => $this->goal,
            'level' => $this->level->value,
            'weeks' => $this->weeks,
            'active' => $this->active,
            'days_count' => (int) $this->days_count,
            ...$this->originFields(),
            'days' => DayResource::collection($this->whenLoaded('days')),
        ];
    }
}
