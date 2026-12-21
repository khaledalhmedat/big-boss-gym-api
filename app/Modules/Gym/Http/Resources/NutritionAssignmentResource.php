<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\MemberNutritionPlan;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * A nutrition plan assigned to a player. `id` is the assignment id (for PATCH /member-nutrition-plans/{id}).
 *
 * @mixin MemberNutritionPlan
 */
class NutritionAssignmentResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'plan' => ['id' => $this->plan->id, 'name' => $this->plan->name, 'calories' => $this->plan->calories],
            'start_date' => $this->date($this->start_date),
            'end_date' => $this->date($this->end_date),
            'active' => $this->active,
            'request_id' => $this->request_id,
        ];
    }
}
