<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Enums\AppointmentStatus;
use App\Modules\Gym\Http\Requests\Appointments\ListAppointmentsRequest;
use App\Modules\Gym\Http\Requests\Appointments\SaveAppointmentRequest;
use App\Modules\Gym\Http\Requests\Appointments\UpdateAppointmentStatusRequest;
use App\Modules\Gym\Http\Resources\AppointmentResource;
use App\Modules\Gym\Repositories\AppointmentRepository;
use App\Modules\Gym\Repositories\PlayerRepository;
use App\Modules\Gym\Services\AppointmentService;
use App\Support\Http\Requests\PageRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F06 — appointments (admins and coaches). */
class AppointmentController
{
    public function __construct(
        private readonly AppointmentService $service,
        private readonly AppointmentRepository $appointments,
        private readonly PlayerRepository $players,
    ) {}

    public function index(ListAppointmentsRequest $request): AnonymousResourceCollection
    {
        return AppointmentResource::collection(
            $this->appointments->paginate($request->validated(), $request->perPage(), $request->page()),
        );
    }

    public function store(SaveAppointmentRequest $request): JsonResponse
    {
        return (new AppointmentResource($this->service->create($request->validated())))->response()->setStatusCode(201);
    }

    public function update(SaveAppointmentRequest $request, int $appointment): AppointmentResource
    {
        return new AppointmentResource($this->service->update($this->appointments->findOrFail($appointment), $request->validated()));
    }

    public function updateStatus(UpdateAppointmentStatusRequest $request, int $appointment): AppointmentResource
    {
        $updated = $this->service->changeStatus(
            $this->appointments->findOrFail($appointment),
            AppointmentStatus::from($request->validated('status')),
        );

        return new AppointmentResource($updated);
    }

    public function forPlayer(PageRequest $request, int $player): AnonymousResourceCollection
    {
        $member = $this->players->findOrFail($player);

        return AppointmentResource::collection(
            $this->appointments->paginate(['player_id' => $member->id], $request->perPage(), $request->page()),
        );
    }
}
