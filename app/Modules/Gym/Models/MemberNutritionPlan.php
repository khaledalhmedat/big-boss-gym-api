<?php

namespace App\Modules\Gym\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A nutrition plan assigned to a player. Only one is active at a time.
 *
 * @property int $id
 * @property int $member_id
 * @property int $nutrition_plan_id
 * @property Carbon $start_date
 * @property Carbon|null $end_date
 * @property bool $active
 * @property int|null $request_id
 */
class MemberNutritionPlan extends Model
{
    protected $fillable = ['member_id', 'nutrition_plan_id', 'start_date', 'end_date', 'active', 'request_id', 'assigned_by'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'active' => 'boolean',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(NutritionPlan::class, 'nutrition_plan_id');
    }
}
