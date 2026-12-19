<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\Training\ActiveRequest;
use App\Modules\Gym\Http\Requests\Training\ListProgramsRequest;
use App\Modules\Gym\Http\Requests\Training\MoveRequest;
use App\Modules\Gym\Http\Requests\Training\SaveDayExerciseRequest;
use App\Modules\Gym\Http\Requests\Training\SaveDayRequest;
use App\Modules\Gym\Http\Requests\Training\SaveProgramRequest;
use App\Modules\Gym\Http\Resources\DayExerciseResource;
use App\Modules\Gym\Http\Resources\DayResource;
use App\Modules\Gym\Http\Resources\ProgramResource;
use App\Modules\Gym\Repositories\TrainingProgramRepository;
use App\Modules\Gym\Services\TrainingProgramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** F08 — training programs, their days and each day's exercises (admins and coaches). */
class TrainingProgramController
{
    public function __construct(
        private readonly TrainingProgramService $service,
        private readonly TrainingProgramRepository $programs,
    ) {}

    // ---- Programs -----------------------------------------------------------

    public function index(ListProgramsRequest $request): AnonymousResourceCollection
    {
        return ProgramResource::collection($this->programs->paginate(
            $request->validated('q'),
            $request->validated('active'),
            $request->perPage(),
            $request->page(),
        ));
    }

    public function store(SaveProgramRequest $request): JsonResponse
    {
        return (new ProgramResource($this->programs->create($request->validated())))->response()->setStatusCode(201);
    }

    /** The program with days[] and each day's exercises. */
    public function show(int $program): ProgramResource
    {
        return new ProgramResource($this->programs->findWithDaysOrFail($program));
    }

    public function update(SaveProgramRequest $request, int $program): ProgramResource
    {
        // PUT replaces the whole program: optional fields that are left out become empty.
        $data = $request->validated() + ['description' => null, 'goal' => null, 'weeks' => null];

        return new ProgramResource($this->programs->update($this->programs->findOrFail($program), $data));
    }

    public function setActive(ActiveRequest $request, int $program): ProgramResource
    {
        return new ProgramResource($this->programs->update(
            $this->programs->findOrFail($program),
            ['active' => $request->boolean('active')],
        ));
    }

    // ---- Days ---------------------------------------------------------------

    public function storeDay(SaveDayRequest $request, int $program): JsonResponse
    {
        $day = $this->service->addDay($this->programs->findOrFail($program), $request->validated());

        return (new DayResource($day))->response()->setStatusCode(201);
    }

    public function updateDay(SaveDayRequest $request, int $day): DayResource
    {
        return new DayResource($this->programs->updateDay($this->programs->findDayOrFail($day), $request->validated() + ['notes' => null]));
    }

    /** Deletes the day and its exercises. */
    public function destroyDay(int $day): Response
    {
        $this->service->deleteDay($this->programs->findDayOrFail($day));

        return response()->noContent();
    }

    /** Returns the program's days in their new order. */
    public function moveDay(MoveRequest $request, int $day): AnonymousResourceCollection
    {
        return DayResource::collection($this->service->moveDay($this->programs->findDayOrFail($day), $request->validated('direction')));
    }

    // ---- Exercises of a day -------------------------------------------------

    public function storeDayExercise(SaveDayExerciseRequest $request, int $day): JsonResponse
    {
        $item = $this->service->addExercise($this->programs->findDayOrFail($day), $request->validated());

        return (new DayExerciseResource($item))->response()->setStatusCode(201);
    }

    public function updateDayExercise(SaveDayExerciseRequest $request, int $item): DayExerciseResource
    {
        return new DayExerciseResource($this->programs->updateDayExercise(
            $this->programs->findDayExerciseOrFail($item),
            $request->validated(),
        ));
    }

    public function destroyDayExercise(int $item): Response
    {
        $this->service->deleteExercise($this->programs->findDayExerciseOrFail($item));

        return response()->noContent();
    }

    /** Returns the day's exercises in their new order. */
    public function moveDayExercise(MoveRequest $request, int $item): AnonymousResourceCollection
    {
        return DayExerciseResource::collection(
            $this->service->moveExercise($this->programs->findDayExerciseOrFail($item), $request->validated('direction')),
        );
    }
}
