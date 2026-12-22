<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\Me\MeListRequest;
use App\Modules\Gym\Http\Resources\AppointmentResource;
use App\Modules\Gym\Http\Resources\MeasurementResource;
use App\Modules\Gym\Http\Resources\PhotoResource;
use App\Modules\Gym\Http\Resources\SessionResource;
use App\Modules\Gym\Http\Resources\SessionSummaryResource;
use App\Modules\Gym\Models\Attendance;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Repositories\AppointmentRepository;
use App\Modules\Gym\Repositories\AttendanceRepository;
use App\Modules\Gym\Repositories\ExerciseRepository;
use App\Modules\Gym\Repositories\MeasurementRepository;
use App\Modules\Gym\Repositories\PhotoRepository;
use App\Modules\Gym\Repositories\PlayerRepository;
use App\Modules\Gym\Repositories\WorkoutRepository;
use App\Modules\Gym\Services\MeasurementService;
use App\Modules\Gym\Services\MeService;
use App\Modules\Gym\Services\WorkoutService;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * F13 — the player app (/me). Players only; every route returns the signed-in player's
 * own data, takes no player id, and never returns amounts.
 */
class MeController
{
    public function __construct(
        private readonly MeService $me,
        private readonly PlayerRepository $players,
        private readonly AttendanceRepository $attendances,
        private readonly MeasurementRepository $measurements,
        private readonly MeasurementService $measurementService,
        private readonly PhotoRepository $photos,
        private readonly WorkoutRepository $workouts,
        private readonly WorkoutService $workoutService,
        private readonly ExerciseRepository $exercises,
        private readonly AppointmentRepository $appointments,
    ) {}

    public function home(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->me->home($this->player($request))]);
    }

    public function subscription(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->me->subscription($this->player($request))]);
    }

    /** { data:[{id,date,time}], meta, days[], count } */
    public function attendance(MeListRequest $request): AnonymousResourceCollection
    {
        $player = $this->player($request);
        [$from, $to] = $this->me->monthRange($request->validated('month'));
        $days = $this->attendances->daysFor($player->id, $from, $to);

        $list = $this->attendances->forPlayer($player->id, $from, $to, $request->perPage(), $request->page());
        $list->setCollection($list->getCollection()->map(fn (Attendance $a) => [
            'id' => $a->id,
            'date' => $a->date->toDateString(),
            'time' => substr($a->time, 0, 5),
        ]));

        return JsonResource::collection($list)->additional(['days' => $days, 'count' => count($days)]);
    }

    /** Paginated measurements (newest first) + latest_delta + series. */
    public function measurements(MeListRequest $request): AnonymousResourceCollection
    {
        $all = $this->measurements->forPlayer($this->player($request)->id);
        $page = new LengthAwarePaginator($all->forPage($request->page(), $request->perPage())->values(), $all->count(), $request->perPage(), $request->page());

        return MeasurementResource::collection($page)->additional([
            'latest_delta' => $this->measurementService->latestDelta($all),
            'series' => $this->me->series($all),
        ]);
    }

    public function photos(Request $request): AnonymousResourceCollection
    {
        return PhotoResource::collection($this->photos->forPlayer($this->player($request)->id));
    }

    public function trainingProgram(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->me->trainingProgram($this->player($request))]);
    }

    public function workoutSessions(MeListRequest $request): AnonymousResourceCollection
    {
        return SessionSummaryResource::collection(
            $this->workouts->forPlayer($this->player($request)->id, $request->perPage(), $request->page()),
        );
    }

    /** Only the player's own sessions, otherwise 403. */
    public function workoutSession(Request $request, int $session): SessionResource
    {
        $found = $this->workouts->findOrFail($session);

        if ($found->member_id !== $this->player($request)->id) {
            throw ApiException::of(ErrorCode::Forbidden);
        }

        return new SessionResource($found);
    }

    public function progress(MeListRequest $request, int $exercise): JsonResponse
    {
        $this->exercises->findOrFail($exercise);

        return response()->json(['data' => $this->workoutService->progress(
            $this->player($request),
            $exercise,
            $request->validated('from'),
            $request->validated('to'),
        )]);
    }

    public function nutritionPlan(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->me->nutritionPlan($this->player($request))]);
    }

    public function appointments(MeListRequest $request): AnonymousResourceCollection
    {
        return AppointmentResource::collection($this->appointments->paginate(
            ['player_id' => $this->player($request)->id, 'status' => $request->validated('status')],
            $request->perPage(),
            $request->page(),
        ));
    }

    /** The signed-in player's member row; a player account without one gets 403. */
    private function player(Request $request): Member
    {
        return $this->players->findByUser($request->user()) ?? throw ApiException::of(ErrorCode::Forbidden);
    }
}
