<?php

namespace App\Modules\Gym\Events;

use App\Modules\Gym\Models\MemberNutritionPlan;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A nutrition plan was assigned to a player. F12 sends the player a "nutrition_assigned" notification. */
class NutritionPlanAssigned implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly MemberNutritionPlan $assignment) {}
}
