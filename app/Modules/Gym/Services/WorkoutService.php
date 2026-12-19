<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\Performance;
use App\Modules\Gym\Models\TrainingDay;
use App\Modules\Gym\Models\WorkoutSession;
use App\Modules\Gym\Repositories\TrainingProgramRepository;
use App\Modules\Gym\Repositories\WorkoutRepository;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;

/** F09 — workout sessions, recorded sets, and progress per exercise. */
class WorkoutService
{
    public function __construct(
        private readonly WorkoutRepository $workouts,
        private readonly TrainingProgramRepository $programs,
    ) {}

    /** Starts a session for one day of a program, with an empty sets[] list. */
    public function start(Member $player, int $programId, int $dayId, string $date): WorkoutSession
    {
        $program = $this->programs->findOrFail($programId);
        $day = $this->programs->findDayOrFail($dayId);

        if ($day->training_program_id !== $program->id) {
            throw ApiException::forField(ErrorCode::ValidationFailed, 'training_program_day_id', __('errors.day_not_in_program'));
        }

        return $this->workouts->create([
            'member_id' => $player->id,
            'training_program_id' => $program->id,
            'training_program_day_id' => $day->id,
            'date' => $date,
            'program_name' => $program->name,
            'day_name' => $day->name,
            'exercises' => $this->copyExercises($day),
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Records a set (PUT): creates it, or updates it when that set number exists.
     *
     * @return array{0: Performance, 1: bool} the set, and whether it was new
     */
    public function recordSet(WorkoutSession $session, array $data): array
    {
        $item = $session->exerciseItem((int) $data['training_day_exercise_id']);

        if ($item === null) {
            throw ApiException::forField(ErrorCode::ValidationFailed, 'training_day_exercise_id', __('errors.exercise_not_in_session'));
        }

        $performance = $this->workouts->saveSet($session, $item['id'], (int) $data['set_number'], [
            'exercise_id' => $item['exercise']['id'],
            'actual_reps' => (int) $data['actual_reps'],
            'actual_weight' => $data['actual_weight'],
            'rpe' => $data['rpe'] ?? null,
        ]);

        return [$performance, $performance->wasRecentlyCreated];
    }

    /**
     * best: the heaviest set (more reps wins a tie); points: one per day, oldest first.
     *
     * @return array{best: ?array, points: list<array>}
     */
    public function progress(Member $player, int $exerciseId, ?string $from, ?string $to): array
    {
        $sets = $this->workouts->setsOfExercise($player->id, $exerciseId, $from, $to)
            ->map(fn ($set) => [
                'date' => substr((string) $set->date, 0, 10),
                'weight' => (float) $set->actual_weight,
                'reps' => (int) $set->actual_reps,
                'rpe' => $set->rpe === null ? null : (float) $set->rpe,
            ]);

        $best = $sets->sort(fn ($a, $b) => [$b['weight'], $b['reps']] <=> [$a['weight'], $a['reps']])->first();

        $points = $sets->groupBy('date')->map(function ($day, $date) {
            $rpes = $day->pluck('rpe')->filter(fn ($rpe) => $rpe !== null);

            return [
                'date' => $date,
                'max_weight' => $day->max('weight'),
                'total_reps' => $day->sum('reps'),
                'avg_rpe' => $rpes->isEmpty() ? null : round($rpes->avg(), 1),
            ];
        })->values()->all();

        return [
            'best' => $best ? ['actual_weight' => $best['weight'], 'actual_reps' => $best['reps'], 'date' => $best['date']] : null,
            'points' => $points,
        ];
    }

    /** The day's exercises in the day_exercise shape, frozen into the session. */
    private function copyExercises(TrainingDay $day): array
    {
        return $day->exercises()->with('exercise:id,name,primary_muscle,equipment')->get()
            ->map(fn ($item) => [
                'id' => $item->id,
                'exercise' => [
                    'id' => $item->exercise->id,
                    'name' => $item->exercise->name,
                    'primary_muscle' => $item->exercise->primary_muscle,
                    'equipment' => $item->exercise->equipment,
                ],
                'sort_order' => $item->sort_order,
                'sets' => $item->sets,
                'reps' => $item->reps,
                'rest_seconds' => $item->rest_seconds,
                'notes' => $item->notes,
            ])
            ->all();
    }
}
