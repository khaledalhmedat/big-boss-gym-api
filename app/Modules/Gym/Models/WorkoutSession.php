<?php

namespace App\Modules\Gym\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $member_id
 * @property Carbon $date
 * @property string $program_name
 * @property string $day_name
 * @property list<array<string, mixed>> $exercises copy of the day's exercises
 * @property string|null $coach_note
 */
class WorkoutSession extends Model
{
    protected $fillable = [
        'member_id', 'training_program_id', 'training_program_day_id', 'date',
        'program_name', 'day_name', 'exercises', 'coach_note', 'player_note', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'exercises' => 'array',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function performances(): HasMany
    {
        return $this->hasMany(Performance::class)->orderBy('training_day_exercise_id')->orderBy('set_number');
    }

    /** The copied day_exercise with this id, or null if it is not part of the session. */
    public function exerciseItem(int $trainingDayExerciseId): ?array
    {
        return collect($this->exercises)->firstWhere('id', $trainingDayExerciseId);
    }
}
