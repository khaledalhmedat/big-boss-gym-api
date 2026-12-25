<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\MemberTrainingProgram;
use Illuminate\Database\Eloquent\Collection;

class TrainingAssignmentRepository
{
    private const PROGRAM = 'program:id,name,description,goal,level,weeks,owner_member_id';

    /** All of a player's assignments, the active one first, then newest first. */
    public function forPlayer(int $memberId): Collection
    {
        return MemberTrainingProgram::query()
            ->where('member_id', $memberId)
            ->with(self::PROGRAM)
            ->orderByDesc('active')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();
    }

    public function findOrFail(int $id): MemberTrainingProgram
    {
        return MemberTrainingProgram::query()->with(self::PROGRAM)->findOrFail($id);
    }

    /** Ends every other active assignment of the player: active = false, end_date = $endDate. */
    public function closeActive(int $memberId, string $endDate, ?int $exceptId = null): void
    {
        MemberTrainingProgram::query()
            ->where('member_id', $memberId)
            ->where('active', true)
            ->when($exceptId, fn ($q, $id) => $q->whereKeyNot($id))
            ->lockForUpdate()
            ->get()
            ->each(fn (MemberTrainingProgram $assignment) => $assignment->update([
                'active' => false,
                'end_date' => $assignment->end_date === null || $assignment->end_date->toDateString() > $endDate
                    ? $endDate
                    : $assignment->end_date,
            ]));
    }

    public function create(array $data): MemberTrainingProgram
    {
        return MemberTrainingProgram::query()->create($data)->load(self::PROGRAM);
    }

    public function update(MemberTrainingProgram $assignment, array $data): MemberTrainingProgram
    {
        $assignment->update($data);

        return $assignment->load(self::PROGRAM);
    }
}
