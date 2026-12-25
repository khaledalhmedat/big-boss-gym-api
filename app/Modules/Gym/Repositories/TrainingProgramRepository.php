<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\TrainingDay;
use App\Modules\Gym\Models\TrainingDayExercise;
use App\Modules\Gym\Models\TrainingProgram;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Programs, their days, and the exercises of each day. */
class TrainingProgramRepository
{
    private const EXERCISE = 'exercise:id,name,primary_muscle,equipment';

    public function paginate(?string $search, mixed $active, int $perPage, int $page): LengthAwarePaginator
    {
        return TrainingProgram::query()
            ->withCount('days')
            ->whereNull('owner_member_id') // the club's programs only; players' own programs stay out
            ->when($search, fn (Builder $q, string $search) => $q->where('name', 'like', "%{$search}%"))
            ->when($active !== null, fn (Builder $q) => $q->where('active', (bool) $active))
            ->orderByDesc('active')
            ->orderBy('name')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findOrFail(int $id): TrainingProgram
    {
        return TrainingProgram::query()->withCount('days')->findOrFail($id);
    }

    /** The program with days[] and each day's exercises. */
    public function findWithDaysOrFail(int $id): TrainingProgram
    {
        return TrainingProgram::query()
            ->withCount('days')
            ->with('days.exercises.'.self::EXERCISE)
            ->findOrFail($id);
    }

    public function create(array $data): TrainingProgram
    {
        return TrainingProgram::query()->create($data)->loadCount('days');
    }

    public function update(TrainingProgram $program, array $data): TrainingProgram
    {
        $program->update($data);

        return $program->loadCount('days');
    }

    // ---- Days ---------------------------------------------------------------

    public function findDayOrFail(int $id): TrainingDay
    {
        return TrainingDay::query()->findOrFail($id);
    }

    public function createDay(array $data): TrainingDay
    {
        return TrainingDay::query()->create($data)->load('exercises.'.self::EXERCISE);
    }

    public function updateDay(TrainingDay $day, array $data): TrainingDay
    {
        $day->update($data);

        return $day->load('exercises.'.self::EXERCISE);
    }

    public function deleteDay(TrainingDay $day): void
    {
        $day->delete(); // its exercises go with it (cascade)
    }

    public function daysOf(int $programId): Collection
    {
        return TrainingDay::query()
            ->where('training_program_id', $programId)
            ->with('exercises.'.self::EXERCISE)
            ->orderBy('sort_order')
            ->get();
    }

    // ---- Exercises of a day -------------------------------------------------

    public function findDayExerciseOrFail(int $id): TrainingDayExercise
    {
        return TrainingDayExercise::query()->findOrFail($id);
    }

    public function createDayExercise(array $data): TrainingDayExercise
    {
        return TrainingDayExercise::query()->create($data)->load(self::EXERCISE);
    }

    public function updateDayExercise(TrainingDayExercise $item, array $data): TrainingDayExercise
    {
        $item->update($data);

        return $item->load(self::EXERCISE);
    }

    public function deleteDayExercise(TrainingDayExercise $item): void
    {
        $item->delete();
    }

    public function exercisesOf(int $dayId): Collection
    {
        return TrainingDayExercise::query()
            ->where('training_program_day_id', $dayId)
            ->with(self::EXERCISE)
            ->orderBy('sort_order')
            ->get();
    }
}
