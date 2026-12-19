<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\Subscriptions\SavePlanRequest;
use App\Modules\Gym\Http\Resources\PlanResource;
use App\Modules\Gym\Repositories\PlanRepository;
use App\Modules\Gym\Services\PlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F04 — plans (admin). The list has no pagination. */
class PlanController
{
    public function __construct(
        private readonly PlanService $service,
        private readonly PlanRepository $plans,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        return PlanResource::collection($this->plans->all());
    }

    public function store(SavePlanRequest $request): JsonResponse
    {
        return (new PlanResource($this->service->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(SavePlanRequest $request, int $plan): PlanResource
    {
        return new PlanResource($this->service->update($this->plans->findOrFail($plan), $request->validated()));
    }
}
