<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\MemberNutritionPlan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class NutritionAssignmentRepository
{
    private const PLAN = 'plan:id,name,calories';

    /** All of a player's assignments, the active one first, then newest first. */
    public function forPlayer(int $memberId): Collection
    {
        return MemberNutritionPlan::query()
            ->where('member_id', $memberId)
            ->with(self::PLAN)
            ->orderByDesc('active')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();
    }

    /** GET /member-nutrition: every player with their active plan (or none). */
    public function playersWithCurrentPlan(?string $search, int $perPage, int $page): LengthAwarePaginator
    {
        return Member::query()
            ->select(['id', 'name'])
            ->with('currentNutrition.'.self::PLAN)
            ->when($search, fn (Builder $q, string $search) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findOrFail(int $id): MemberNutritionPlan
    {
        return MemberNutritionPlan::query()->with(self::PLAN)->findOrFail($id);
    }

    /** Ends every other active assignment of the player: active = false, end_date = $endDate. */
    public function closeActive(int $memberId, string $endDate, ?int $exceptId = null): void
    {
        MemberNutritionPlan::query()
            ->where('member_id', $memberId)
            ->where('active', true)
            ->when($exceptId, fn ($q, $id) => $q->whereKeyNot($id))
            ->lockForUpdate()
            ->get()
            ->each(fn (MemberNutritionPlan $assignment) => $assignment->update([
                'active' => false,
                'end_date' => $assignment->end_date === null || $assignment->end_date->toDateString() > $endDate
                    ? $endDate
                    : $assignment->end_date,
            ]));
    }

    public function create(array $data): MemberNutritionPlan
    {
        return MemberNutritionPlan::query()->create($data)->load(self::PLAN);
    }

    public function update(MemberNutritionPlan $assignment, array $data): MemberNutritionPlan
    {
        $assignment->update($data);

        return $assignment->load(self::PLAN);
    }
}
