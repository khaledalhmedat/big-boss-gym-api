<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\TrainingDayExercise;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "day_exercise": sets is a number, reps is text ("8-12").
 *
 * @mixin TrainingDayExercise
 */
class DayExerciseResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'exercise' => [
                'id' => $this->exercise->id,
                'name' => $this->exercise->name,
                'primary_muscle' => $this->exercise->primary_muscle,
                'equipment' => $this->exercise->equipment,
            ],
            'sort_order' => $this->sort_order,
            'sets' => $this->sets,
            'reps' => $this->reps,
            'rest_seconds' => $this->rest_seconds,
            'notes' => $this->notes,
        ];
    }
}
