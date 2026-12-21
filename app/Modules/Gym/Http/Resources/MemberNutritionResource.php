<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Member;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * A line of GET /member-nutrition. current_plan is flat: id is the PLAN id.
 *
 * @mixin Member
 */
class MemberNutritionResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        $current = $this->currentNutrition;

        return [
            'player' => ['id' => $this->id, 'name' => $this->name],
            'current_plan' => $current ? [
                'id' => $current->plan->id,
                'name' => $current->plan->name,
                'calories' => $current->plan->calories,
                'start_date' => $this->date($current->start_date),
            ] : null,
        ];
    }
}
