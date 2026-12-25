<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\Me\PlayerNoteRequest;
use App\Modules\Gym\Http\Requests\Me\SaveOwnProgramRequest;
use App\Modules\Gym\Http\Requests\Me\StartOwnSessionRequest;
use App\Modules\Gym\Http\Requests\Training\SaveDayExerciseRequest;
use App\Modules\Gym\Http\Requests\Training\SaveDayRequest;
use App\Modules\Gym\Http\Requests\Workouts\SavePerformanceRequest;
use App\Modules\Gym\Http\Resources\DayExerciseResource;
use App\Modules\Gym\Http\Resources\DayResource;
use App\Modules\Gym\Http\Resources\PerformanceResource;
use App\Modules\Gym\Http\Resources\ProgramResource;
use App\Modules\Gym\Http\Resources\SessionResource;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Repositories\PlayerRepository;
use App\Modules\Gym\Repositories\TrainingProgramRepository;
use App\Modules\Gym\Repositories\WorkoutRepository;
use App\Modules\Gym\Services\SelfTrainingService;
use App\Modules\Gym\Services\TrainingProgramService;
use App\Modules\Gym\Services\WorkoutService;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Self-training under /me (players only): the player builds their own program and logs
 * their own workouts. Records are looked up first (404), then checked by the policies:
 * a club or coach program, or another player's data, gives 403.
 */
class MeTrainingController
{
    public function __construct(
        private readonly SelfTrainingService $selfTraining,
        private readonly TrainingProgramService $programService,
        private readonly TrainingProgramRepository $programs,
        private readonly WorkoutService $workoutService,
        private readonly WorkoutRepository $workouts,
        private readonly PlayerRepository $players,
    ) {}

    // ---- Own program ----------------------------------------------------------

    /** Creates the program and makes it the player's current one. */
    public function storeProgram(SaveOwnProgramRequest $request): JsonResponse
    {
        $program = $this->selfTraining->createProgram($this->player($request), $request->validated());

        return (new ProgramResource($program))->response()->setStatusCode(201);
    }

    public function storeDay(SaveDayRequest $request, int $program): JsonResponse
    {
        $found = $this->programs->findOrFail($program);
        Gate::authorize('manage', $found);

        return (new DayResource($this->programService->addDay($found, $request->validated())))->response()->setStatusCode(201);
    }

    public function destroyDay(int $day): Response
    {
        $found = $this->programs->findDayOrFail($day);
        Gate::authorize('manage', $found->program);

        $this->programService->deleteDay($found);

        return response()->noContent();
    }

    public function storeDayExercise(SaveDayExerciseRequest $request, int $day): JsonResponse
    {
        $found = $this->programs->findDayOrFail($day);
        Gate::authorize('manage', $found->program);

        return (new DayExerciseResource($this->programService->addExercise($found, $request->validated())))->response()->setStatusCode(201);
    }

    public function updateDayExercise(SaveDayExerciseRequest $request, int $item): DayExerciseResource
    {
        $found = $this->programs->findDayExerciseOrFail($item);
        Gate::authorize('manage', $found->day->program);

        return new DayExerciseResource($this->programs->updateDayExercise($found, $request->validated()));
    }

    public function destroyDayExercise(int $item): Response
    {
        $found = $this->programs->findDayExerciseOrFail($item);
        Gate::authorize('manage', $found->day->program);

        $this->programService->deleteExercise($found);

        return response()->noContent();
    }

    // ---- Own workouts ---------------------------------------------------------

    /** Starts a session on the player's own program or one assigned to them. */
    public function storeSession(StartOwnSessionRequest $request): JsonResponse
    {
        $player = $this->player($request);
        Gate::authorize('train', $this->programs->findOrFail((int) $request->validated('training_program_id')));

        $session = $this->workoutService->start(
            $player,
            (int) $request->validated('training_program_id'),
            (int) $request->validated('training_program_day_id'),
            $request->validated('date'),
        );

        return (new SessionResource($session))->response()->setStatusCode(201);
    }

    /** 201 for a new set, 200 when that set number was already recorded. */
    public function savePerformance(SavePerformanceRequest $request, int $session): JsonResponse
    {
        $found = $this->workouts->findOrFail($session);
        Gate::authorize('manage', $found);

        [$performance, $created] = $this->workoutService->recordSet($found, $request->validated());

        return (new PerformanceResource($performance))->response()->setStatusCode($created ? 201 : 200);
    }

    public function destroyPerformance(int $performance): Response
    {
        $found = $this->workouts->findPerformanceOrFail($performance);
        Gate::authorize('manage', $found->session);

        $this->workouts->deletePerformance($found);

        return response()->noContent();
    }

    public function updateSession(PlayerNoteRequest $request, int $session): SessionResource
    {
        $found = $this->workouts->findOrFail($session);
        Gate::authorize('manage', $found);

        return new SessionResource($this->workouts->update($found, ['player_note' => $request->validated('player_note')]));
    }

    /** The signed-in player's member row; a player account without one gets 403. */
    private function player(Request $request): Member
    {
        return $this->players->findByUser($request->user()) ?? throw ApiException::of(ErrorCode::Forbidden);
    }
}
