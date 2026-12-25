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
 * @property int|null $owner_member_id set when a player built it for themselves (custom program)
 */
class TrainingProgram extends Model
{
    protected $fillable = ['name', 'description', 'goal', 'level', 'weeks', 'active', 'owner_member_id'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return [
            'level' => ProgramLevel::class,
            'weeks' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** A player built this program for themselves. */
    public function isCustom(): bool
    {
        return $this->owner_member_id !== null;
    }

    /**
     * The fields every "program" shape carries to say who made it:
     * is_custom = a player built it for themselves; created_by = "player" | "staff".
     *
     * @return array{is_custom: bool, created_by: string}
     */
    public function originFields(): array
    {
        return ['is_custom' => $this->isCustom(), 'created_by' => $this->isCustom() ? 'player' : 'staff'];
    }

    public function days(): HasMany
    {
        return $this->hasMany(TrainingDay::class, 'training_program_id')->orderBy('sort_order');
    }
}
