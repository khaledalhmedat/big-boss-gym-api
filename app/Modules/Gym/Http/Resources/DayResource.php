<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\TrainingDay;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin TrainingDay */
class DayResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sort_order' => $this->sort_order,
            'notes' => $this->notes,
            'exercises' => DayExerciseResource::collection($this->exercises),
        ];
    }
}
