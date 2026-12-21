<?php

namespace App\Modules\Gym\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $nutrition_plan_id
 * @property string $name
 * @property int $sort_order
 */
class NutritionMeal extends Model
{
    protected $fillable = ['nutrition_plan_id', 'name', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(NutritionPlan::class, 'nutrition_plan_id');
    }

    public function foods(): HasMany
    {
        return $this->hasMany(NutritionMealFood::class)->orderBy('id');
    }

    /**
     * Sum of the meal's foods (foods.food must be loaded).
     *
     * @return array{calories: float, protein: float, carbs: float, fat: float}
     */
    public function totals(): array
    {
        return NutritionTotals::sum($this->foods->map(fn (NutritionMealFood $item) => $item->values()));
    }
}
