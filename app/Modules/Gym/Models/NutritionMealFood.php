<?php

namespace App\Modules\Gym\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A food inside a meal. Its calories / protein / carbs / fat are food value × quantity,
 * calculated on the fly (never stored).
 *
 * @property int $id
 * @property int $nutrition_meal_id
 * @property int $food_id
 * @property string $quantity
 */
class NutritionMealFood extends Model
{
    protected $table = 'nutrition_meal_foods';

    protected $fillable = ['nutrition_meal_id', 'food_id', 'quantity'];

    public function meal(): BelongsTo
    {
        return $this->belongsTo(NutritionMeal::class, 'nutrition_meal_id');
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }

    /** @return array{calories: float, protein: float, carbs: float, fat: float} */
    public function values(): array
    {
        $values = [];

        foreach (Food::NUTRIENTS as $nutrient) {
            $values[$nutrient] = (float) bcmul($this->food->{$nutrient}, $this->quantity, 2);
        }

        return $values;
    }
}
