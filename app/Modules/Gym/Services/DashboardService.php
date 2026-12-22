<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Enums\SubscriptionStatus;
use App\Modules\Gym\Http\Resources\AppointmentResource;
use App\Modules\Gym\Http\Resources\TaskResource;
use App\Modules\Gym\Models\Subscription;
use App\Modules\Gym\Repositories\ReportRepository;
use App\Support\Audit\ActivityFeed;
use App\Support\Time\GymClock;

/**
 * F17 — GET /dashboard (admin): today's numbers and what needs attention.
 *
 * Amounts are per currency { SYP, USD }; gym money is in api.gym.currency (SYP), so USD is "0.00".
 * "Soon" means within 7 days.
 */
class DashboardService
{
    public const SOON_DAYS = 7;

    private const LIST_SIZE = 10;

    public function __construct(private readonly ReportRepository $reports) {}

    public function build(): array
    {
        $today = GymClock::today();
        $soon = GymClock::now()->addDays(self::SOON_DAYS)->toDateString();
        $monthStart = GymClock::now()->startOfMonth()->toDateString();

        return [
            'stats' => [
                'players_total' => $this->reports->playersTotal(),
                'active_subscriptions' => $this->reports->subscriptionsWithStatus(SubscriptionStatus::Active),
                'pending_subscriptions' => $this->reports->subscriptionsWithStatus(SubscriptionStatus::PendingPayment),
                'expiring_soon' => $this->reports->renewals($today, $soon)->count(),
                'revenue_month' => self::money($this->reports->paymentsSum($monthStart, $today)),
                'payments_today' => self::money($this->reports->paymentsSum($today, $today)),
                'outstanding' => self::money($this->reports->outstanding()),
                'attendance_today' => $this->reports->attendanceOn($today),
            ],
            'renewals' => $this->reports->renewals($today, $soon, self::LIST_SIZE)->map(fn (Subscription $s) => [
                'subscription_id' => $s->id,
                'player' => ['id' => $s->member->id, 'name' => $s->member->name],
                'plan_name' => $s->plan->name,
                'end_date' => $s->end_date->toDateString(),
                'days_left' => $s->daysLeft(),
                'remaining' => $s->remaining(),
            ])->values(),
            'tasks_due' => TaskResource::collection($this->reports->tasksDue($soon, self::LIST_SIZE))->resolve(),
            'appointments_upcoming' => AppointmentResource::collection($this->reports->upcomingAppointments($today, self::LIST_SIZE))->resolve(),
            'recent_activity' => $this->reports->recentActivity(self::LIST_SIZE)->map(ActivityFeed::entry(...))->values(),
        ];
    }

    /** "125000.00" → { SYP: "125000.00", USD: "0.00" } (the gym currency gets the amount). */
    public static function money(string $amount): array
    {
        return array_merge(['SYP' => '0.00', 'USD' => '0.00'], [config('api.gym.currency') => $amount]);
    }
}
