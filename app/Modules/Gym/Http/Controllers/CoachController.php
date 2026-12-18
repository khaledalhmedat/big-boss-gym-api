<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\ListCoachesRequest;
use App\Modules\Gym\Http\Requests\ReassignPlayersRequest;
use App\Modules\Gym\Http\Requests\SaveCoachRequest;
use App\Modules\Gym\Http\Requests\UpdateCoachStatusRequest;
use App\Modules\Gym\Http\Resources\ActivationCodeResource;
use App\Modules\Gym\Http\Resources\CoachResource;
use App\Modules\Gym\Repositories\CoachRepository;
use App\Modules\Gym\Services\CoachService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F02 — coaches. Admin only, except lookup() which coaches can use too (see routes). */
class CoachController
{
    public function __construct(
        private readonly CoachService $service,
        private readonly CoachRepository $coaches,
    ) {}

    public function index(ListCoachesRequest $request): AnonymousResourceCollection
    {
        $coaches = $this->coaches->paginate(
            $request->validated('q'),
            $request->validated('status'),
            $request->perPage(),
            $request->page(),
        );

        return CoachResource::collection($coaches);
    }

    public function store(SaveCoachRequest $request): JsonResponse
    {
        [$coach, $code] = $this->service->create($request->validated());

        return response()->json([
            'data' => [
                'coach' => new CoachResource($coach),
                'activation' => new ActivationCodeResource($code),
            ],
        ], 201);
    }

    public function show(int $coach): CoachResource
    {
        return new CoachResource($this->coaches->findWithPlayersOrFail($coach));
    }

    public function update(SaveCoachRequest $request, int $coach): CoachResource
    {
        $updated = $this->service->update($this->coaches->findOrFail($coach), $request->validated());

        return new CoachResource($updated);
    }

    public function updateStatus(UpdateCoachStatusRequest $request, int $coach): CoachResource
    {
        $updated = $this->service->changeStatus($this->coaches->findOrFail($coach), $request->validated('status'));

        return new CoachResource($updated);
    }

    public function regenerateActivationCode(int $coach): ActivationCodeResource
    {
        $code = $this->service->regenerateActivationCode($this->coaches->findOrFail($coach));

        return new ActivationCodeResource($code);
    }

    public function reassignPlayers(ReassignPlayersRequest $request, int $coach): JsonResponse
    {
        $moved = $this->service->reassignPlayers(
            $this->coaches->findOrFail($coach),
            $this->coaches->findOrFail((int) $request->validated('to_coach_id')),
        );

        return response()->json(['data' => ['moved_count' => $moved]]);
    }

    /** GET /lookups/coaches — id and name only, for dropdowns. */
    public function lookup(): JsonResponse
    {
        return response()->json(['data' => $this->coaches->lookup()->map->only(['id', 'name'])->values()]);
    }
}
