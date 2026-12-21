<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Models\User;
use App\Modules\Gym\Http\Requests\ProgramRequests\ListProgramRequestsRequest;
use App\Modules\Gym\Http\Requests\ProgramRequests\RejectProgramRequestRequest;
use App\Modules\Gym\Http\Requests\ProgramRequests\StoreProgramRequestRequest;
use App\Modules\Gym\Http\Resources\ProgramRequestResource;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Repositories\PlayerRepository;
use App\Modules\Gym\Repositories\ProgramRequestRepository;
use App\Modules\Gym\Services\ProgramRequestService;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use App\Support\Http\Requests\PageRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F11 — program requests. Players create and read their own; admins and coaches handle them. */
class ProgramRequestController
{
    public function __construct(
        private readonly ProgramRequestService $service,
        private readonly ProgramRequestRepository $requests,
        private readonly PlayerRepository $players,
    ) {}

    /** POST /program-requests (player) */
    public function store(StoreProgramRequestRequest $request): JsonResponse
    {
        $created = $this->service->create($this->playerOf($request->user()), $request->validated());

        return (new ProgramRequestResource($created))->response()->setStatusCode(201);
    }

    /** GET /me/program-requests (player) — their own requests only. */
    public function mine(PageRequest $request): AnonymousResourceCollection
    {
        $player = $this->playerOf($request->user());

        return ProgramRequestResource::collection(
            $this->requests->paginate(['player_id' => $player->id], $request->perPage(), $request->page()),
        );
    }

    /** GET /program-requests (admin, coach) */
    public function index(ListProgramRequestsRequest $request): AnonymousResourceCollection
    {
        return ProgramRequestResource::collection($this->requests->paginate($request->validated(), $request->perPage(), $request->page()));
    }

    /** GET /program-requests/{id} — admins, coaches, or the player who sent it. */
    public function show(Request $request, int $programRequest): ProgramRequestResource
    {
        $found = $this->requests->findOrFail($programRequest);
        $user = $request->user();

        if ($user->hasRole(UserRole::Player) && $found->member_id !== $this->playerOf($user)->id) {
            throw ApiException::of(ErrorCode::Forbidden);
        }

        return new ProgramRequestResource($found);
    }

    /** POST /program-requests/{id}/reject (admin, coach) */
    public function reject(RejectProgramRequestRequest $request, int $programRequest): ProgramRequestResource
    {
        return new ProgramRequestResource($this->service->reject(
            $this->requests->findOrFail($programRequest),
            $request->validated('reason'),
        ));
    }

    private function playerOf(User $user): Member
    {
        return $this->players->findByUser($user) ?? throw ApiException::of(ErrorCode::Forbidden);
    }
}
