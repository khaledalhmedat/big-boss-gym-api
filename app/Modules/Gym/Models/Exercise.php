<?php

namespace App\Modules\Gym\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $primary_muscle
 * @property list<string> $secondary_muscles
 * @property string|null $type
 * @property string|null $equipment
 * @property string|null $instructions
 * @property string|null $notes
 * @property bool $active
 */
class Exercise extends Model
{
    protected $fillable = ['name', 'primary_muscle', 'secondary_muscles', 'type', 'equipment', 'instructions', 'notes', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return [
            'secondary_muscles' => 'array',
            'active' => 'boolean',
        ];
    }
}
