<?php

namespace App\Modules\Gym\Models;

use App\Modules\Gym\Enums\ProgramLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property string|null $goal
 * @property ProgramLevel $level
 * @property int|null $weeks
 * @property bool $active
 */
class TrainingProgram extends Model
{
    protected $fillable = ['name', 'description', 'goal', 'level', 'weeks', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return [
            'level' => ProgramLevel::class,
            'weeks' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function days(): HasMany
    {
        return $this->hasMany(TrainingDay::class, 'training_program_id')->orderBy('sort_order');
    }
}
