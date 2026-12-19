<?php

namespace App\Modules\Gym\Http\Requests\Workouts;

use App\Support\Http\Requests\ApiFormRequest;

/** PUT /workout-sessions/{id}/performances — weight 0 is fine for body-weight exercises. */
class SavePerformanceRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'training_day_exercise_id' => ['required', 'integer'],
            'set_number' => ['required', 'integer', 'min:1', 'max:50'],
            'actual_reps' => ['required', 'integer', 'min:1', 'max:1000'],
            'actual_weight' => ['required', 'numeric', 'min:0', 'max:1000', 'decimal:0,2'],
            'rpe' => ['nullable', 'numeric', 'min:1', 'max:10', 'decimal:0,1'],
        ];
    }
}
