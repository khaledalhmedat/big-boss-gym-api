<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Models\TrainingDay;
use App\Modules\Gym\Models\TrainingDayExercise;
use App\Modules\Gym\Models\TrainingProgram;
use App\Modules\Gym\Repositories\TrainingProgramRepository;
use App\Support\Ordering;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** F08 — building programs: days in order, and exercises in order inside each day. */
class TrainingProgramService
{
    public function __construct(private readonly TrainingProgramRepository $programs) {}

    public function addDay(TrainingProgram $program, array $data): TrainingDay
    {
        return DB::transaction(fn () => $this->programs->createDay([
            'training_program_id' => $program->id,
            'name' => $data['name'],
            'notes' => $data['notes'] ?? null,
            'sort_order' => Ordering::next(TrainingDay::class, 'training_program_id', $program->id),
        ]));
    }

    public function deleteDay(TrainingDay $day): void
    {
        DB::transaction(function () use ($day) {
            $this->programs->deleteDay($day);
            Ordering::close(TrainingDay::class, 'training_program_id', $day->training_program_id);
        });
    }

    /** @return Collection<int, TrainingDay> the program's days in their new order */
    public function moveDay(TrainingDay $day, string $direction): Collection
    {
        DB::transaction(fn () => Ordering::move($day, 'training_program_id', $direction));

        return $this->programs->daysOf($day->training_program_id);
    }

    public function addExercise(TrainingDay $day, array $data): TrainingDayExercise
    {
        return DB::transaction(fn () => $this->programs->createDayExercise([
            'training_program_day_id' => $day->id,
            'exercise_id' => (int) $data['exercise_id'],
            'sets' => (int) $data['sets'],
            'reps' => (string) $data['reps'],
            'rest_seconds' => $data['rest_seconds'] ?? null,
            'notes' => $data['notes'] ?? null,
            'sort_order' => Ordering::next(TrainingDayExercise::class, 'training_program_day_id', $day->id),
        ]));
    }

    public function deleteExercise(TrainingDayExercise $item): void
    {
        DB::transaction(function () use ($item) {
            $this->programs->deleteDayExercise($item);
            Ordering::close(TrainingDayExercise::class, 'training_program_day_id', $item->training_program_day_id);
        });
    }

    /** @return Collection<int, TrainingDayExercise> the day's exercises in their new order */
    public function moveExercise(TrainingDayExercise $item, string $direction): Collection
    {
        DB::transaction(fn () => Ordering::move($item, 'training_program_day_id', $direction));

        return $this->programs->exercisesOf($item->training_program_day_id);
    }
}
