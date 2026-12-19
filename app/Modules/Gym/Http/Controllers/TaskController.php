<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Enums\TaskStatus;
use App\Modules\Gym\Http\Requests\Tasks\ListTasksRequest;
use App\Modules\Gym\Http\Requests\Tasks\SaveTaskRequest;
use App\Modules\Gym\Http\Requests\Tasks\UpdateTaskStatusRequest;
use App\Modules\Gym\Http\Resources\TaskResource;
use App\Modules\Gym\Repositories\TaskRepository;
use App\Modules\Gym\Services\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F18 — internal tasks (admins and coaches). */
class TaskController
{
    public function __construct(
        private readonly TaskService $service,
        private readonly TaskRepository $tasks,
    ) {}

    public function index(ListTasksRequest $request): AnonymousResourceCollection
    {
        return TaskResource::collection($this->tasks->paginate($request->validated(), $request->perPage(), $request->page()));
    }

    public function store(SaveTaskRequest $request): JsonResponse
    {
        return (new TaskResource($this->service->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(SaveTaskRequest $request, int $task): TaskResource
    {
        return new TaskResource($this->service->update($this->tasks->findOrFail($task), $request->validated()));
    }

    public function updateStatus(UpdateTaskStatusRequest $request, int $task): TaskResource
    {
        $updated = $this->service->changeStatus($this->tasks->findOrFail($task), TaskStatus::from($request->validated('status')));

        return new TaskResource($updated);
    }

    /** GET /lookups/staff — coaches and admins, no pagination. */
    public function staff(): JsonResponse
    {
        $staff = $this->tasks->staff()->map(fn ($user) => [
            'id' => $user->id,
            'name' => $user->name,
            'role' => $user->role->value,
        ]);

        return response()->json(['data' => $staff->values()]);
    }
}
