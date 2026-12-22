<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Gym\Http\Requests\AttendanceReportRequest;
use App\Modules\Gym\Http\Requests\PlayersReportRequest;
use App\Modules\Gym\Http\Requests\SubscriptionReportRequest;
use App\Modules\Gym\Services\DashboardService;
use App\Modules\Gym\Services\GymReportService;
use App\Support\Http\Export\Csv;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** F17 — gym dashboard and reports (admin). Reports answer ?format=csv with the rows as CSV. */
class DashboardController
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly GymReportService $reports,
    ) {}

    public function dashboard(): JsonResponse
    {
        return response()->json(['data' => $this->dashboard->build()]);
    }

    public function subscriptions(SubscriptionReportRequest $request): Response
    {
        $report = $this->reports->subscriptions($request->from(), $request->to(), $request->validated());

        return $request->wantsCsv() ? Csv::download('subscriptions', $report['rows']) : response()->json(['data' => $report]);
    }

    public function attendance(AttendanceReportRequest $request): Response
    {
        $report = $this->reports->attendance($request->from(), $request->to(), $request->validated('player_id'));

        return $request->wantsCsv() ? Csv::download('attendance', $report['rows']) : response()->json(['data' => $report]);
    }

    public function players(PlayersReportRequest $request): Response
    {
        $report = $this->reports->players($request->validated());

        return $request->wantsCsv() ? Csv::download('players', $report['rows']) : response()->json(['data' => $report]);
    }
}
