<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Enums\AppointmentStatus;
use App\Modules\Gym\Enums\SubscriptionStatus;
use App\Modules\Gym\Enums\TaskStatus;
use App\Modules\Gym\Models\Appointment;
use App\Modules\Gym\Models\Attendance;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\Payment;
use App\Modules\Gym\Models\Subscription;
use App\Modules\Gym\Models\Task;
use App\Support\Audit\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** F17 — the queries behind the gym dashboard and the gym reports. */
class ReportRepository
{
    // ---- Dashboard ------------------------------------------------------------

    public function playersTotal(): int
    {
        return Member::query()->count();
    }

    public function subscriptionsWithStatus(SubscriptionStatus $status): int
    {
        return Subscription::query()->where('status', $status)->count();
    }

    /** Σ payments received between two gym dates (inclusive). */
    public function paymentsSum(string $from, string $to): string
    {
        $sum = Payment::query()->where('status', 'completed')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)->sum('amount');

        return bcadd((string) $sum, '0', 2);
    }

    /** What players still owe, over every subscription. */
    public function outstanding(): string
    {
        $sum = Subscription::query()->whereColumn('paid', '<', 'price')->sum(DB::raw('price - paid'));

        return bcadd((string) $sum, '0', 2);
    }

    public function attendanceOn(string $date): int
    {
        return Attendance::query()->whereDate('date', $date)->count();
    }

    /** Players' newest subscriptions that end between the two dates (not renewed yet). */
    public function renewals(string $from, string $until, ?int $limit = null): Collection
    {
        return Subscription::query()
            ->with(['member:id,name', 'plan:id,name'])
            ->where('status', '!=', SubscriptionStatus::Expired)
            ->whereDate('end_date', '>=', $from)
            ->whereDate('end_date', '<=', $until)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('subscriptions as newer')
                ->whereColumn('newer.member_id', 'subscriptions.member_id')
                ->whereColumn('newer.end_date', '>', 'subscriptions.end_date'))
            ->orderBy('end_date')
            ->orderBy('id')
            ->when($limit, fn (Builder $q, int $n) => $q->limit($n))
            ->get();
    }

    /** Open tasks due by $until (overdue ones included), soonest first. */
    public function tasksDue(string $until, int $limit): Collection
    {
        return Task::query()
            ->with(['assignee:id,name', 'member:id,name'])
            ->where('status', '!=', TaskStatus::Done)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $until)
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function upcomingAppointments(string $today, int $limit): Collection
    {
        return Appointment::query()
            ->with(['member:id,name', 'trainer:id,name'])
            ->where('status', AppointmentStatus::Scheduled)
            ->whereDate('date', '>=', $today)
            ->orderBy('date')
            ->orderBy('time')
            ->limit($limit)
            ->get();
    }

    public function recentActivity(int $limit): Collection
    {
        return AuditLog::query()->with('user:id,name')->orderByDesc('id')->limit($limit)->get();
    }

    // ---- Reports --------------------------------------------------------------

    /**
     * Subscriptions that started between the two dates.
     *
     * @param  array{status?: ?string}  $filters
     */
    public function subscriptions(string $from, string $to, array $filters): Builder
    {
        return Subscription::query()
            ->whereDate('start_date', '>=', $from)
            ->whereDate('start_date', '<=', $to)
            ->when($filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s));
    }

    /** @return array{count: int, total: string, paid: string} */
    public function subscriptionTotals(Builder $query): array
    {
        $row = (clone $query)->toBase()->selectRaw('COUNT(*) AS c, COALESCE(SUM(price), 0) AS total, COALESCE(SUM(paid), 0) AS paid')->first();

        return ['count' => (int) $row->c, 'total' => bcadd((string) $row->total, '0', 2), 'paid' => bcadd((string) $row->paid, '0', 2)];
    }

    /** One row per player: visits and last visit between the two dates. */
    public function attendanceByPlayer(string $from, string $to, ?int $playerId): \Illuminate\Support\Collection
    {
        return Attendance::query()
            ->toBase()
            ->join('members', 'members.id', '=', 'attendances.member_id')
            ->whereDate('attendances.date', '>=', $from)
            ->whereDate('attendances.date', '<=', $to)
            ->when($playerId, fn ($q, int $id) => $q->where('attendances.member_id', $id))
            ->groupBy('attendances.member_id', 'members.name')
            ->selectRaw('attendances.member_id AS id, members.name AS name, COUNT(*) AS visits, MAX(attendances.date) AS last_visit')
            ->orderByDesc('visits')
            ->orderBy('members.name')
            ->get();
    }

    /**
     * Players with their newest subscription and what they owe in total.
     *
     * @param  array{status?: ?string, plan_id?: ?int, coach_id?: ?int}  $filters
     */
    public function players(array $filters): Collection
    {
        $status = $filters['status'] ?? null;

        return Member::query()
            ->with('currentSubscription.plan:id,name')
            ->addSelect(['balance_due' => Subscription::query()
                ->selectRaw('COALESCE(SUM(price - paid), 0)')
                ->whereColumn('subscriptions.member_id', 'members.id')])
            ->when($filters['coach_id'] ?? null, fn (Builder $q, int $id) => $q->where('coach_id', $id))
            ->when($filters['plan_id'] ?? null, fn (Builder $q, int $id) => $q->whereHas('currentSubscription', fn (Builder $s) => $s->where('plan_id', $id)))
            ->when($status === 'none', fn (Builder $q) => $q->doesntHave('subscriptions'))
            ->when($status && $status !== 'none', fn (Builder $q) => $q->whereHas('currentSubscription', fn (Builder $s) => $s->where('status', $status)))
            ->orderBy('name')
            ->get();
    }
}
