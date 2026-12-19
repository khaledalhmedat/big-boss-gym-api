<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Enums\MemberStatus;
use App\Modules\Gym\Http\Requests\Players\ListPlayersRequest;
use App\Modules\Gym\Http\Requests\Players\SavePlayerRequest;
use App\Modules\Gym\Http\Requests\Players\TimelineRequest;
use App\Modules\Gym\Http\Requests\Players\UpdatePlayerStatusRequest;
use App\Modules\Gym\Http\Resources\ActivationCodeResource;
use App\Modules\Gym\Http\Resources\PlayerDetailResource;
use App\Modules\Gym\Http\Resources\PlayerResource;
use App\Modules\Gym\Http\Resources\TimelineEntryResource;
use App\Modules\Gym\Repositories\PlayerRepository;
use App\Modules\Gym\Services\PlayerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** F03 — players. Admins and coaches; changing the status is admin only (see routes). */
class PlayerController
{
    public function __construct(
        private readonly PlayerService $service,
        private readonly PlayerRepository $players,
    ) {}

    public function index(ListPlayersRequest $request): AnonymousResourceCollection
    {
        $players = $this->players->paginate(
            $request->validated('q'),
            $request->validated('coach_id') ? (int) $request->validated('coach_id') : null,
            $request->validated('account_status'),
            $request->perPage(),
            $request->page(),
        );

        return PlayerResource::collection($players);
    }

    public function store(SavePlayerRequest $request): JsonResponse
    {
        [$player, $code] = $this->service->create($request->validated());

        return response()->json([
            'data' => [
                'player' => new PlayerResource($player),
                'activation' => new ActivationCodeResource($code),
            ],
        ], 201);
    }

    public function show(int $player): PlayerDetailResource
    {
        return new PlayerDetailResource($this->players->findWithCountsOrFail($player));
    }

    public function update(SavePlayerRequest $request, int $player): PlayerResource
    {
        $updated = $this->service->update($this->players->findOrFail($player), $request->validated());

        return new PlayerResource($updated);
    }

    public function updateStatus(UpdatePlayerStatusRequest $request, int $player): PlayerResource
    {
        $updated = $this->service->changeStatus(
            $this->players->findOrFail($player),
            MemberStatus::from($request->validated('status')),
        );

        return new PlayerResource($updated);
    }

    public function regenerateActivationCode(int $player): ActivationCodeResource
    {
        return new ActivationCodeResource($this->service->regenerateActivationCode($this->players->findOrFail($player)));
    }

    public function revokeActivationCode(int $player): Response
    {
        $this->service->revokeActivationCode($this->players->findOrFail($player));

        return response()->noContent();
    }

    public function timeline(TimelineRequest $request, int $player): AnonymousResourceCollection
    {
        $entries = $this->service->timeline($this->players->findOrFail($player), $request->perPage(), $request->page());

        return TimelineEntryResource::collection($entries);
    }
}
