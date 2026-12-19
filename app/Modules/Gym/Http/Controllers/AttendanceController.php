<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\Attendance\ListAttendanceRequest;
use App\Modules\Gym\Http\Requests\Attendance\StoreAttendanceRequest;
use App\Modules\Gym\Http\Resources\AttendanceResource;
use App\Modules\Gym\Repositories\AttendanceRepository;
use App\Modules\Gym\Repositories\PlayerRepository;
use App\Modules\Gym\Services\AttendanceService;
use App\Support\Time\GymClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F05 — attendance (admins and coaches). */
class AttendanceController
{
    public function __construct(
        private readonly AttendanceService $service,
        private readonly AttendanceRepository $attendances,
        private readonly PlayerRepository $players,
    ) {}

    public function store(StoreAttendanceRequest $request): JsonResponse
    {
        $attendance = $this->service->checkIn($this->players->findOrFail((int) $request->validated('player_id')));

        return (new AttendanceResource($attendance))->response()->setStatusCode(201);
    }

    /** GET /attendance — one day (today by default). meta.total is the day's count. */
    public function index(ListAttendanceRequest $request): AnonymousResourceCollection
    {
        $list = $this->attendances->forDay(
            $request->validated('date') ?? GymClock::today(),
            $request->validated('player_id') ? (int) $request->validated('player_id') : null,
            $request->perPage(),
            $request->page(),
        );

        return AttendanceResource::collection($list);
    }

    /** GET /players/{id}/attendance?month=YYYY-MM — the list plus days[] and count beside data and meta. */
    public function forPlayer(ListAttendanceRequest $request, int $player): AnonymousResourceCollection
    {
        $member = $this->players->findOrFail($player);
        $month = CarbonImmutable::createFromFormat('Y-m-d', ($request->validated('month') ?? GymClock::now()->format('Y-m')).'-01');
        $from = $month->startOfMonth()->toDateString();
        $to = $month->endOfMonth()->toDateString();

        $days = $this->attendances->daysFor($member->id, $from, $to);

        return AttendanceResource::collection(
            $this->attendances->forPlayer($member->id, $from, $to, $request->perPage(), $request->page()),
        )->additional(['days' => $days, 'count' => count($days)]);
    }
}
