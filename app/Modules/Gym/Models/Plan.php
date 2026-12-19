<?php

namespace App\Modules\Gym\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property int $months
 * @property string $price decimal as string, e.g. "125000.00"
 * @property bool $active
 */
class Plan extends Model
{
    protected $fillable = ['name', 'months', 'price', 'active'];

    protected function casts(): array
    {
        return [
            'months' => 'integer',
            'price' => 'decimal:2',
            'active' => 'boolean',
        ];
    }
}
