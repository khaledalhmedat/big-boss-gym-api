<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Gym\Http\Requests\Training\ActiveRequest;
use App\Modules\Gym\Http\Requests\Training\ListExercisesRequest;
use App\Modules\Gym\Http\Requests\Training\SaveExerciseRequest;
use App\Modules\Gym\Http\Resources\ExerciseResource;
use App\Modules\Gym\Repositories\ExerciseRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F08 — the exercise library (admins and coaches). Plain CRUD, so no service class. */
class ExerciseController
{
    public function __construct(private readonly ExerciseRepository $exercises) {}

    public function index(ListExercisesRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        // Players build their own program from the library: active exercises only.
        if ($request->user()->hasRole(UserRole::Player)) {
            $filters['active'] = true;
        }

        return ExerciseResource::collection($this->exercises->paginate($filters, $request->perPage(), $request->page()));
    }

    public function store(SaveExerciseRequest $request): JsonResponse
    {
        return (new ExerciseResource($this->exercises->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(SaveExerciseRequest $request, int $exercise): ExerciseResource
    {
        // PUT replaces the whole exercise: optional fields that are left out become empty.
        $data = $request->validated() + ['secondary_muscles' => null, 'type' => null, 'equipment' => null, 'instructions' => null, 'notes' => null];

        return new ExerciseResource($this->exercises->update($this->exercises->findOrFail($exercise), $data));
    }

    /** An inactive exercise stays in existing programs but cannot be added to new days. */
    public function setActive(ActiveRequest $request, int $exercise): ExerciseResource
    {
        return new ExerciseResource($this->exercises->update(
            $this->exercises->findOrFail($exercise),
            ['active' => $request->boolean('active')],
        ));
    }
}
