<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\Subscription;
use App\Modules\Gym\Repositories\ReportRepository;
use App\Support\Http\Export\Csv;
use Carbon\CarbonImmutable;

/**
 * F17 — gym reports: { summary, rows[] }. The summary covers every matching record;
 * rows stop at Csv::MAX_ROWS (the same rows go to the CSV export).
 */
class GymReportService
{
    public function __construct(private readonly ReportRepository $reports) {}

    /** Subscriptions that started between from and to. */
    public function subscriptions(string $from, string $to, array $filters): array
    {
        $query = $this->reports->subscriptions($from, $to, $filters);
        $totals = $this->reports->subscriptionTotals($query);

        $rows = $query->with(['member:id,name', 'plan:id,name'])
            ->orderByDesc('start_date')->orderByDesc('id')
            ->limit(Csv::MAX_ROWS)->get()
            ->map(fn (Subscription $s) => [
                'player' => ['id' => $s->member->id, 'name' => $s->member->name],
                'plan_name' => $s->plan->name,
                'status' => $s->status->value,
                'start_date' => $s->start_date->toDateString(),
                'end_date' => $s->end_date->toDateString(),
                'price' => $s->price,
                'paid' => $s->paid,
                'remaining' => $s->remaining(),
            ]);

        return [
            'summary' => $totals + ['remaining' => bcsub($totals['total'], $totals['paid'], 2)],
            'rows' => $rows->values()->all(),
        ];
    }

    /** avg_per_day = visits ÷ days in the range. */
    public function attendance(string $from, string $to, ?int $playerId): array
    {
        $rows = $this->reports->attendanceByPlayer($from, $to, $playerId);
        $visits = (int) $rows->sum('visits');
        $days = CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;

        return [
            'summary' => [
                'total_visits' => $visits,
                'unique_players' => $rows->count(),
                'avg_per_day' => round($visits / $days, 2),
            ],
            'rows' => $rows->take(Csv::MAX_ROWS)->map(fn ($row) => [
                'player' => ['id' => (int) $row->id, 'name' => $row->name],
                'visits' => (int) $row->visits,
                'last_visit' => substr((string) $row->last_visit, 0, 10),
            ])->values()->all(),
        ];
    }

    /**
     * Players with the status of their newest subscription (none = never subscribed)
     * and balance_due = what they still owe over all their subscriptions.
     */
    public function players(array $filters): array
    {
        $players = $this->reports->players($filters);
        $statuses = $players->map(fn (Member $m) => $m->currentSubscription?->status->value);

        return [
            'summary' => [
                'total' => $players->count(),
                'active' => $statuses->filter(fn ($s) => $s === 'active')->count(),
                'expired' => $statuses->filter(fn ($s) => $s === 'expired')->count(),
                'pending' => $statuses->filter(fn ($s) => $s === 'pending_payment')->count(),
            ],
            'rows' => $players->take(Csv::MAX_ROWS)->map(fn (Member $m) => [
                'player' => ['id' => $m->id, 'name' => $m->name],
                'plan_name' => $m->currentSubscription?->plan->name,
                'status' => $m->currentSubscription?->status->value ?? 'none',
                'end_date' => $m->currentSubscription?->end_date->toDateString(),
                'balance_due' => bcadd((string) $m->balance_due, '0', 2),
            ])->values()->all(),
        ];
    }
}
