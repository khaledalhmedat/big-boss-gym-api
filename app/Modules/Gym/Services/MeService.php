<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Http\Resources\AppointmentResource;
use App\Modules\Gym\Http\Resources\DayResource;
use App\Modules\Gym\Http\Resources\MealResource;
use App\Modules\Gym\Http\Resources\MeasurementResource;
use App\Modules\Gym\Models\Measurement;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\Subscription;
use App\Modules\Gym\Repositories\AppointmentRepository;
use App\Modules\Gym\Repositories\AttendanceRepository;
use App\Modules\Gym\Repositories\NutritionPlanRepository;
use App\Modules\Gym\Repositories\SubscriptionRepository;
use App\Modules\Gym\Repositories\TrainingProgramRepository;
use App\Support\Time\GymClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * F13 — builds the player's own screens (/me). Never returns amounts or other players' data.
 */
class MeService
{
    public function __construct(
        private readonly SubscriptionRepository $subscriptions,
        private readonly AttendanceRepository $attendances,
        private readonly AppointmentRepository $appointments,
        private readonly TrainingProgramRepository $programs,
        private readonly NutritionPlanRepository $plans,
        private readonly TrainingAssignmentService $training,
        private readonly NutritionAssignmentService $nutrition,
    ) {}

    /** GET /me/home */
    public function home(Member $player): array
    {
        $current = $player->loadMissing(['currentSubscription', 'latestMeasurement'])->currentSubscription;
        $month = GymClock::now();
        $days = $this->attendances->daysFor($player->id, $month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString());

        return [
            'player' => ['id' => $player->id, 'name' => $player->name],
            'subscription' => $current ? [
                'status' => $current->status->value,
                'end_date' => $current->end_date->toDateString(),
                'days_left' => $current->daysLeft(),
            ] : null,
            'attendance_month' => ['month' => $month->format('Y-m'), 'days' => $days, 'count' => count($days)],
            'measurement_latest' => $player->latestMeasurement ? new MeasurementResource($player->latestMeasurement) : null,
            'appointments_upcoming' => AppointmentResource::collection($this->appointments->upcomingFor($player->id, GymClock::today(), 5)),
        ];
    }

    /** GET /me/subscription — the newest subscription and the older ones, without amounts. */
    public function subscription(Member $player): array
    {
        $all = $this->subscriptions->allFor($player->id);
        /** @var Subscription|null $current */
        $current = $all->first();

        return [
            'status' => $current?->status->value,
            'end_date' => $current?->end_date->toDateString(),
            'days_left' => $current?->daysLeft(),
            'plan' => $current ? ['name' => $current->plan->name, 'months' => $current->plan->months] : null,
            'start_date' => $current?->start_date->toDateString(),
            'history' => $all->skip(1)->values()->map(fn (Subscription $s) => [
                'plan' => ['name' => $s->plan->name],
                'start_date' => $s->start_date->toDateString(),
                'end_date' => $s->end_date->toDateString(),
                'status' => $s->status->value,
            ])->all(),
        ];
    }

    /** { from, to } of a YYYY-MM month (this month by default). */
    public function monthRange(?string $month): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', ($month ?? GymClock::now()->format('Y-m')).'-01');

        return [$start->startOfMonth()->toDateString(), $start->endOfMonth()->toDateString()];
    }

    /**
     * series: { weight: [{ date, value }], ... } oldest → newest; fields never measured are left out.
     *
     * @param  Collection<int, Measurement>  $newestFirst
     */
    public function series(Collection $newestFirst): object
    {
        $series = [];

        foreach (Measurement::FIELDS as $field) {
            if ($field === 'height') {
                continue; // the spec's series has no height
            }

            $points = $newestFirst->reverse()
                ->filter(fn (Measurement $m) => $m->{$field} !== null)
                ->map(fn (Measurement $m) => ['date' => $m->date->toDateString(), 'value' => $m->number($field)])
                ->values()
                ->all();

            if ($points !== []) {
                $series[$field] = $points;
            }
        }

        return (object) $series;
    }

    /** GET /me/training-program → { current: { program, days[], start_date, end_date } | null } */
    public function trainingProgram(Member $player): array
    {
        $current = $this->training->forPlayer($player)['current'];

        if ($current === null) {
            return ['current' => null];
        }

        $program = $current->program;

        return ['current' => [
            'program' => [
                'id' => $program->id,
                'name' => $program->name,
                'description' => $program->description,
                'goal' => $program->goal,
                'level' => $program->level->value,
                'weeks' => $program->weeks,
                ...$program->originFields(),
            ],
            'days' => DayResource::collection($this->programs->daysOf($program->id)),
            'start_date' => $current->start_date->toDateString(),
            'end_date' => $current->end_date?->toDateString(),
        ]];
    }

    /** GET /me/nutrition-plan → { current: { plan, meals[], totals, start_date } | null } */
    public function nutritionPlan(Member $player): array
    {
        $current = $this->nutrition->forPlayer($player)['current'];

        if ($current === null) {
            return ['current' => null];
        }

        $plan = $this->plans->findWithMealsOrFail($current->nutrition_plan_id);

        return ['current' => [
            'plan' => ['id' => $plan->id, 'name' => $plan->name, 'goal' => $plan->goal, 'calories' => $plan->calories],
            'meals' => MealResource::collection($plan->meals),
            'totals' => $plan->totals(),
            'start_date' => $current->start_date->toDateString(),
        ]];
    }
}
