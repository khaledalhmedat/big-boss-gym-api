<?php

namespace App\Modules\Shop\Http\Controllers;

use App\Modules\Shop\Http\Requests\DateRangeRequest;
use App\Modules\Shop\Http\Requests\ReasonRequest;
use App\Modules\Shop\Http\Requests\StoreSaleRequest;
use App\Modules\Shop\Http\Requests\StoreSaleReturnRequest;
use App\Modules\Shop\Http\Resources\SaleResource;
use App\Modules\Shop\Http\Resources\SaleReturnResource;
use App\Modules\Shop\Repositories\SaleRepository;
use App\Modules\Shop\Services\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F15 §17.4 — sales and returns (admin). */
class SaleController
{
    public function __construct(
        private readonly SaleService $service,
        private readonly SaleRepository $sales,
    ) {}

    /** Without lines: q = invoice number. */
    public function index(DateRangeRequest $request): AnonymousResourceCollection
    {
        return SaleResource::collection($this->sales->sales($request->validated(), $request->perPage(), $request->page()));
    }

    public function store(StoreSaleRequest $request): JsonResponse
    {
        return (new SaleResource($this->service->create($request->validated())))->response()->setStatusCode(201);
    }

    public function show(int $sale): SaleResource
    {
        return new SaleResource($this->sales->findOrFail($sale));
    }

    public function void(ReasonRequest $request, int $sale): SaleResource
    {
        return new SaleResource($this->service->void($this->sales->findOrFail($sale), $request->validated('reason')));
    }

    public function storeReturn(StoreSaleReturnRequest $request, int $sale): JsonResponse
    {
        $return = $this->service->returnItems($this->sales->findOrFail($sale), $request->validated());

        return (new SaleReturnResource($return))->response()->setStatusCode(201);
    }

    public function returns(DateRangeRequest $request): AnonymousResourceCollection
    {
        return SaleReturnResource::collection($this->sales->returns(
            $request->validated('from'),
            $request->validated('to'),
            $request->perPage(),
            $request->page(),
        ));
    }
}
