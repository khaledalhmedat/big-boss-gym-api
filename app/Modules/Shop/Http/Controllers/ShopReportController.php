<?php

namespace App\Modules\Shop\Http\Controllers;

use App\Modules\Shop\Http\Requests\TopProductsReportRequest;
use App\Modules\Shop\Http\Resources\AuditLogResource;
use App\Modules\Shop\Repositories\ShopReportRepository;
use App\Modules\Shop\Services\ShopReportService;
use App\Support\Http\Export\Csv;
use App\Support\Http\Requests\PageRequest;
use App\Support\Http\Requests\ReportRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/** F17 — shop dashboard, reports (?format=csv), stock check and audit trail (admin). */
class ShopReportController
{
    public function __construct(
        private readonly ShopReportService $reports,
        private readonly ShopReportRepository $repository,
    ) {}

    public function dashboard(): JsonResponse
    {
        return response()->json(['data' => $this->reports->dashboard()]);
    }

    public function sales(ReportRequest $request): Response
    {
        $report = $this->reports->sales($request->from(), $request->to());

        return $request->wantsCsv() ? Csv::download('sales', $report['rows']) : response()->json(['data' => $report]);
    }

    public function profit(ReportRequest $request): Response
    {
        $report = $this->reports->profit($request->from(), $request->to());

        return $request->wantsCsv() ? Csv::download('profit', $report['rows']) : response()->json(['data' => $report]);
    }

    public function topProducts(TopProductsReportRequest $request): Response
    {
        $rows = $this->reports->topProducts($request->from(), $request->to(), $request->limit());

        return $request->wantsCsv() ? Csv::download('top-products', $rows) : response()->json(['data' => $rows]);
    }

    public function stockValuation(ReportRequest $request): Response
    {
        $report = $this->reports->stockValuation();

        return $request->wantsCsv() ? Csv::download('stock-valuation', $report['rows']) : response()->json(['data' => $report]);
    }

    public function suppliers(ReportRequest $request): Response
    {
        $rows = $this->reports->supplierRows();

        return $request->wantsCsv() ? Csv::download('suppliers', $rows) : response()->json(['data' => $rows]);
    }

    public function verify(): JsonResponse
    {
        return response()->json(['data' => $this->reports->verify()]);
    }

    public function audit(PageRequest $request): AnonymousResourceCollection
    {
        return AuditLogResource::collection($this->repository->audit($request->perPage(), $request->page()));
    }
}
