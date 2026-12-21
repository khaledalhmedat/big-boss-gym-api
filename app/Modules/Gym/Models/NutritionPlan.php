<?php

namespace App\Modules\Gym\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $goal
 * @property int|null $calories daily target
 * @property bool $active
 */
class NutritionPlan extends Model
{
    protected $fillable = ['name', 'goal', 'calories', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return [
            'calories' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function meals(): HasMany
    {
        return $this->hasMany(NutritionMeal::class)->orderBy('sort_order');
    }

    /**
     * Sum of all meals (meals.foods.food must be loaded).
     *
     * @return array{calories: float, protein: float, carbs: float, fat: float}
     */
    public function totals(): array
    {
        return NutritionTotals::sum($this->meals->map(fn (NutritionMeal $meal) => $meal->totals()));
    }
}
