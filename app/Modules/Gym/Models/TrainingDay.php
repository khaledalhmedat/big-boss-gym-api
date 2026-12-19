<?php

namespace App\Modules\Gym\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One day of a training program ("Day A — Chest").
 *
 * @property int $id
 * @property int $training_program_id
 * @property string $name
 * @property string|null $notes
 * @property int $sort_order
 */
class TrainingDay extends Model
{
    protected $table = 'training_program_days';

    protected $fillable = ['training_program_id', 'name', 'notes', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(TrainingProgram::class, 'training_program_id');
    }

    public function exercises(): HasMany
    {
        return $this->hasMany(TrainingDayExercise::class, 'training_program_day_id')->orderBy('sort_order');
    }
}
