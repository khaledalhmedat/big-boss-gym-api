<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\Nutrition\AssignNutritionPlanRequest;
use App\Modules\Gym\Http\Requests\Training\UpdateAssignmentRequest;
use App\Modules\Gym\Http\Resources\MemberNutritionResource;
use App\Modules\Gym\Http\Resources\NutritionAssignmentResource;
use App\Modules\Gym\Repositories\NutritionAssignmentRepository;
use App\Modules\Gym\Repositories\PlayerRepository;
use App\Modules\Gym\Services\NutritionAssignmentService;
use App\Support\Http\Requests\SearchRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F10 — assigning nutrition plans to players (admins and coaches). */
class NutritionAssignmentController
{
    public function __construct(
        private readonly NutritionAssignmentService $service,
        private readonly NutritionAssignmentRepository $assignments,
        private readonly PlayerRepository $players,
    ) {}

    /** GET /member-nutrition — every player with their current plan (or null). */
    public function overview(SearchRequest $request): AnonymousResourceCollection
    {
        return MemberNutritionResource::collection(
            $this->assignments->playersWithCurrentPlan($request->validated('q'), $request->perPage(), $request->page()),
        );
    }

    /** GET /players/{id}/nutrition-plans → { data: { current, history[] } } */
    public function forPlayer(int $player): JsonResponse
    {
        ['current' => $current, 'history' => $history] = $this->service->forPlayer($this->players->findOrFail($player));

        return response()->json(['data' => [
            'current' => $current ? new NutritionAssignmentResource($current) : null,
            'history' => NutritionAssignmentResource::collection($history),
        ]]);
    }

    public function store(AssignNutritionPlanRequest $request, int $player): JsonResponse
    {
        $assignment = $this->service->assign($this->players->findOrFail($player), $request->validated());

        return (new NutritionAssignmentResource($assignment))->response()->setStatusCode(201);
    }

    public function update(UpdateAssignmentRequest $request, int $assignment): NutritionAssignmentResource
    {
        $data = $request->validated();

        if (array_key_exists('active', $data)) {
            $data['active'] = $request->boolean('active');
        }

        return new NutritionAssignmentResource($this->service->update($this->assignments->findOrFail($assignment), $data));
    }
}
