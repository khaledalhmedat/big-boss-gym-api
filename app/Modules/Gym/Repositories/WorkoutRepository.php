<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\Performance;
use App\Modules\Gym\Models\WorkoutSession;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class WorkoutRepository
{
    public function findOrFail(int $id): WorkoutSession
    {
        return WorkoutSession::query()->with('performances')->findOrFail($id);
    }

    public function create(array $data): WorkoutSession
    {
        return WorkoutSession::query()->create($data)->load('performances');
    }

    public function update(WorkoutSession $session, array $data): WorkoutSession
    {
        $session->update($data);

        return $session->load('performances');
    }

    /** A player's sessions, newest first, with the number of recorded sets. */
    public function forPlayer(int $memberId, int $perPage, int $page): LengthAwarePaginator
    {
        return WorkoutSession::query()
            ->where('member_id', $memberId)
            ->withCount('performances')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    /** Creates the set, or updates it if this set number was already recorded. */
    public function saveSet(WorkoutSession $session, int $trainingDayExerciseId, int $setNumber, array $values): Performance
    {
        return Performance::query()->updateOrCreate(
            [
                'workout_session_id' => $session->id,
                'training_day_exercise_id' => $trainingDayExerciseId,
                'set_number' => $setNumber,
            ],
            $values,
        );
    }

    public function findPerformanceOrFail(int $id): Performance
    {
        return Performance::query()->findOrFail($id);
    }

    public function deletePerformance(Performance $performance): void
    {
        $performance->delete();
    }

    /**
     * Every set a player did of one exercise between two dates, with the session date.
     *
     * @return Collection<int, object{date: string, actual_weight: string, actual_reps: int, rpe: ?string}>
     */
    public function setsOfExercise(int $memberId, int $exerciseId, ?string $from, ?string $to): Collection
    {
        return Performance::query()
            ->join('workout_sessions', 'workout_sessions.id', '=', 'performances.workout_session_id')
            ->where('workout_sessions.member_id', $memberId)
            ->where('performances.exercise_id', $exerciseId)
            ->when($from, fn ($q, $from) => $q->whereDate('workout_sessions.date', '>=', $from))
            ->when($to, fn ($q, $to) => $q->whereDate('workout_sessions.date', '<=', $to))
            ->orderBy('workout_sessions.date')
            ->get(['workout_sessions.date', 'performances.actual_weight', 'performances.actual_reps', 'performances.rpe'])
            ->toBase();
    }
}
