<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Exercise;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin Exercise */
class ExerciseResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'primary_muscle' => $this->primary_muscle,
            'secondary_muscles' => $this->secondary_muscles ?? [],
            'type' => $this->type,
            'equipment' => $this->equipment,
            'instructions' => $this->instructions,
            'notes' => $this->notes,
            'active' => $this->active,
        ];
    }
}
