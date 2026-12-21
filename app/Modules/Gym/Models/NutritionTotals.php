<?php

namespace App\Modules\Gym\Models;

use Illuminate\Support\Collection;

/** Adds up { calories, protein, carbs, fat } values. Totals are calculated, never stored. */
class NutritionTotals
{
    /**
     * @param  Collection<int, array<string, float>>  $items
     * @return array{calories: float, protein: float, carbs: float, fat: float}
     */
    public static function sum(Collection $items): array
    {
        $totals = [];

        foreach (Food::NUTRIENTS as $nutrient) {
            $totals[$nutrient] = (float) $items->reduce(fn (string $sum, array $item) => bcadd($sum, (string) $item[$nutrient], 2), '0');
        }

        return $totals;
    }
}
