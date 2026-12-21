<?php

namespace App\Modules\Gym\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A food with its values for ONE unit (e.g. per "100 g" or per "piece").
 *
 * @property int $id
 * @property string $name
 * @property string $unit
 * @property string $calories
 * @property string $protein
 * @property string $carbs
 * @property string $fat
 * @property bool $active
 */
class Food extends Model
{
    public const NUTRIENTS = ['calories', 'protein', 'carbs', 'fat'];

    protected $table = 'foods';

    protected $fillable = ['name', 'unit', 'calories', 'protein', 'carbs', 'fat', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
