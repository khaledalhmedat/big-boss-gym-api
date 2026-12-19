<?php

namespace App\Modules\Gym\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An exercise inside a program day, with its sets / reps / rest.
 *
 * @property int $id
 * @property int $training_program_day_id
 * @property int $exercise_id
 * @property int $sort_order
 * @property int $sets
 * @property string $reps e.g. "8-12"
 * @property int|null $rest_seconds
 * @property string|null $notes
 */
class TrainingDayExercise extends Model
{
    protected $fillable = ['training_program_day_id', 'exercise_id', 'sort_order', 'sets', 'reps', 'rest_seconds', 'notes'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'sets' => 'integer',
            'rest_seconds' => 'integer',
        ];
    }

    public function day(): BelongsTo
    {
        return $this->belongsTo(TrainingDay::class, 'training_program_day_id');
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }
}
