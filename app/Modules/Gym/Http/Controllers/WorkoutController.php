<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\Workouts\ProgressRequest;
use App\Modules\Gym\Http\Requests\Workouts\SavePerformanceRequest;
use App\Modules\Gym\Http\Requests\Workouts\StoreSessionRequest;
use App\Modules\Gym\Http\Requests\Workouts\UpdateSessionRequest;
use App\Modules\Gym\Http\Resources\PerformanceResource;
use App\Modules\Gym\Http\Resources\SessionResource;
use App\Modules\Gym\Http\Resources\SessionSummaryResource;
use App\Modules\Gym\Repositories\ExerciseRepository;
use App\Modules\Gym\Repositories\PlayerRepository;
use App\Modules\Gym\Repositories\WorkoutRepository;
use App\Modules\Gym\Services\WorkoutService;
use App\Support\Http\Requests\PageRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** F09 — recording workouts (admins and coaches). */
class WorkoutController
{
    public function __construct(
        private readonly WorkoutService $service,
        private readonly WorkoutRepository $workouts,
        private readonly PlayerRepository $players,
        private readonly ExerciseRepository $exercises,
    ) {}

    public function store(StoreSessionRequest $request): JsonResponse
    {
        $session = $this->service->start(
            $this->players->findOrFail((int) $request->validated('player_id')),
            (int) $request->validated('training_program_id'),
            (int) $request->validated('training_program_day_id'),
            $request->validated('date'),
        );

        return (new SessionResource($session))->response()->setStatusCode(201);
    }

    public function show(int $session): SessionResource
    {
        return new SessionResource($this->workouts->findOrFail($session));
    }

    /** PATCH /workout-sessions/{id} — the coach's note. */
    public function update(UpdateSessionRequest $request, int $session): SessionResource
    {
        return new SessionResource($this->workouts->update(
            $this->workouts->findOrFail($session),
            ['coach_note' => $request->validated('coach_note')],
        ));
    }

    /** PUT /workout-sessions/{id}/performances — 201 for a new set, 200 when it updated one. */
    public function savePerformance(SavePerformanceRequest $request, int $session): JsonResponse
    {
        [$performance, $created] = $this->service->recordSet($this->workouts->findOrFail($session), $request->validated());

        return (new PerformanceResource($performance))->response()->setStatusCode($created ? 201 : 200);
    }

    public function destroyPerformance(int $performance): Response
    {
        $this->workouts->deletePerformance($this->workouts->findPerformanceOrFail($performance));

        return response()->noContent();
    }

    public function forPlayer(PageRequest $request, int $player): AnonymousResourceCollection
    {
        $member = $this->players->findOrFail($player);

        return SessionSummaryResource::collection($this->workouts->forPlayer($member->id, $request->perPage(), $request->page()));
    }

    /** GET /players/{id}/exercises/{exercise_id}/progress → { data: { best, points[] } } */
    public function progress(ProgressRequest $request, int $player, int $exercise): JsonResponse
    {
        $member = $this->players->findOrFail($player);
        $this->exercises->findOrFail($exercise);

        return response()->json(['data' => $this->service->progress(
            $member,
            $exercise,
            $request->validated('from'),
            $request->validated('to'),
        )]);
    }
}
