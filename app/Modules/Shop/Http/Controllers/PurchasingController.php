<?php

namespace App\Modules\Shop\Http\Controllers;

use App\Modules\Shop\Http\Requests\DateRangeRequest;
use App\Modules\Shop\Http\Requests\OpeningBalanceRequest;
use App\Modules\Shop\Http\Requests\ReasonRequest;
use App\Modules\Shop\Http\Requests\ReceivePurchaseRequest;
use App\Modules\Shop\Http\Requests\SaveSupplierRequest;
use App\Modules\Shop\Http\Requests\StorePurchaseRequest;
use App\Modules\Shop\Http\Requests\StoreSupplierPaymentRequest;
use App\Modules\Shop\Http\Resources\PurchaseResource;
use App\Modules\Shop\Http\Resources\ReceiptResource;
use App\Modules\Shop\Http\Resources\SupplierPaymentResource;
use App\Modules\Shop\Http\Resources\SupplierResource;
use App\Modules\Shop\Models\Supplier;
use App\Modules\Shop\Repositories\PurchasingRepository;
use App\Modules\Shop\Services\PurchasingService;
use App\Support\Http\Requests\SearchRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F15 §17.3 — suppliers, purchases, receipts and supplier payments (admin). */
class PurchasingController
{
    public function __construct(
        private readonly PurchasingService $service,
        private readonly PurchasingRepository $purchasing,
    ) {}

    // ---- Suppliers ----------------------------------------------------------

    public function suppliers(SearchRequest $request): AnonymousResourceCollection
    {
        $page = $this->purchasing->suppliers($request->validated('q'), $request->perPage(), $request->page());
        SupplierResource::$balances = $this->purchasing->balances($page->pluck('id')->all());

        return SupplierResource::collection($page);
    }

    public function storeSupplier(SaveSupplierRequest $request): JsonResponse
    {
        return $this->supplierResponse($this->service->saveSupplier(new Supplier, $request->validated()), 201);
    }

    public function updateSupplier(SaveSupplierRequest $request, int $supplier): JsonResponse
    {
        return $this->supplierResponse($this->service->saveSupplier($this->purchasing->findSupplierOrFail($supplier), $request->validated()));
    }

    private function supplierResponse(Supplier $supplier, int $status = 200): JsonResponse
    {
        SupplierResource::$balances = $this->purchasing->balances([$supplier->id]);

        return (new SupplierResource($supplier))->response()->setStatusCode($status);
    }

    public function statement(DateRangeRequest $request, int $supplier): JsonResponse
    {
        return response()->json(['data' => $this->service->statement(
            $this->purchasing->findSupplierOrFail($supplier),
            $request->validated('from'),
            $request->validated('to'),
        )]);
    }

    public function opening(OpeningBalanceRequest $request, int $supplier): JsonResponse
    {
        $entry = $this->service->opening(
            $this->purchasing->findSupplierOrFail($supplier),
            $request->validated('currency'),
            (string) $request->validated('amount'),
            $request->validated('date'),
        );

        return response()->json(['data' => [
            'id' => $entry->id,
            'supplier_id' => $entry->supplier_id,
            'currency' => $entry->currency->value,
            'amount' => bccomp($entry->credit, '0', 2) > 0 ? '-'.$entry->credit : $entry->debit,
            'date' => $entry->date->toDateString(),
        ]], 201);
    }

    // ---- Purchases ----------------------------------------------------------

    public function purchases(DateRangeRequest $request): AnonymousResourceCollection
    {
        return PurchaseResource::collection($this->purchasing->purchases($request->validated(), $request->perPage(), $request->page()));
    }

    public function storePurchase(StorePurchaseRequest $request): JsonResponse
    {
        return (new PurchaseResource($this->service->createPurchase($request->validated())))->withDetails()->response()->setStatusCode(201);
    }

    public function showPurchase(int $purchase): PurchaseResource
    {
        return (new PurchaseResource($this->purchasing->findPurchaseOrFail($purchase)))->withDetails();
    }

    public function receive(ReceivePurchaseRequest $request, int $purchase): JsonResponse
    {
        $receipt = $this->service->receive($this->purchasing->findPurchaseOrFail($purchase), $request->validated());

        return (new ReceiptResource($receipt))->response()->setStatusCode(201);
    }

    public function cancelPurchase(ReasonRequest $request, int $purchase): PurchaseResource
    {
        return (new PurchaseResource($this->service->cancel($this->purchasing->findPurchaseOrFail($purchase), $request->validated('reason'))))->withDetails();
    }

    public function receipts(DateRangeRequest $request): AnonymousResourceCollection
    {
        $supplierId = $request->validated('supplier_id');

        return ReceiptResource::collection($this->purchasing->receipts($supplierId ? (int) $supplierId : null, $request->perPage(), $request->page()));
    }

    // ---- Supplier payments --------------------------------------------------

    public function payments(DateRangeRequest $request): AnonymousResourceCollection
    {
        $supplierId = $request->validated('supplier_id');

        return SupplierPaymentResource::collection($this->purchasing->payments($supplierId ? (int) $supplierId : null, $request->perPage(), $request->page()));
    }

    /** → the payment fields + balance (the supplier's new balance per currency). */
    public function pay(StoreSupplierPaymentRequest $request): JsonResponse
    {
        [$payment, $balance] = $this->service->pay($request->validated());

        return response()->json(['data' => (new SupplierPaymentResource($payment))->resolve($request) + ['balance' => $balance]], 201);
    }
}
