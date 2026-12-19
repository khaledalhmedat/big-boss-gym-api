<?php

namespace App\Modules\Gym\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recorded set.
 *
 * @property int $id
 * @property int $workout_session_id
 * @property int $training_day_exercise_id
 * @property int $exercise_id
 * @property int $set_number
 * @property int $actual_reps
 * @property string $actual_weight kg, 0 for body-weight exercises
 * @property string|null $rpe 1–10
 */
class Performance extends Model
{
    protected $fillable = ['workout_session_id', 'training_day_exercise_id', 'exercise_id', 'set_number', 'actual_reps', 'actual_weight', 'rpe'];

    protected function casts(): array
    {
        return [
            'set_number' => 'integer',
            'actual_reps' => 'integer',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'workout_session_id');
    }
}
