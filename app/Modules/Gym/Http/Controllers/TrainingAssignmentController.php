<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\Training\AssignProgramRequest;
use App\Modules\Gym\Http\Requests\Training\UpdateAssignmentRequest;
use App\Modules\Gym\Http\Resources\TrainingAssignmentResource;
use App\Modules\Gym\Repositories\PlayerRepository;
use App\Modules\Gym\Repositories\TrainingAssignmentRepository;
use App\Modules\Gym\Services\TrainingAssignmentService;
use Illuminate\Http\JsonResponse;

/** F08 — assigning programs to players (admins and coaches). */
class TrainingAssignmentController
{
    public function __construct(
        private readonly TrainingAssignmentService $service,
        private readonly TrainingAssignmentRepository $assignments,
        private readonly PlayerRepository $players,
    ) {}

    /** GET /players/{id}/training-programs → { data: { current, history[] } } */
    public function forPlayer(int $player): JsonResponse
    {
        ['current' => $current, 'history' => $history] = $this->service->forPlayer($this->players->findOrFail($player));

        return response()->json(['data' => [
            'current' => $current ? new TrainingAssignmentResource($current) : null,
            'history' => TrainingAssignmentResource::collection($history),
        ]]);
    }

    public function store(AssignProgramRequest $request, int $player): JsonResponse
    {
        $assignment = $this->service->assign($this->players->findOrFail($player), $request->validated());

        return (new TrainingAssignmentResource($assignment))->response()->setStatusCode(201);
    }

    public function update(UpdateAssignmentRequest $request, int $assignment): TrainingAssignmentResource
    {
        $data = $request->validated();

        if (array_key_exists('active', $data)) {
            $data['active'] = $request->boolean('active');
        }

        return new TrainingAssignmentResource($this->service->update($this->assignments->findOrFail($assignment), $data));
    }
}
