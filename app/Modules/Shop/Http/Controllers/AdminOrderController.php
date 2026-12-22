<?php

namespace App\Modules\Shop\Http\Controllers;

use App\Modules\Shop\Http\Requests\DeliverOrderRequest;
use App\Modules\Shop\Http\Requests\OrderListRequest;
use App\Modules\Shop\Http\Requests\ReasonRequest;
use App\Modules\Shop\Http\Resources\AdminOrderResource;
use App\Modules\Shop\Repositories\OrderRepository;
use App\Modules\Shop\Services\OrderService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F16 — the admin works through store orders: confirm → ready → deliver, or cancel. */
class AdminOrderController
{
    public function __construct(
        private readonly OrderService $service,
        private readonly OrderRepository $orders,
    ) {}

    /** Without lines: q = order number or customer name. */
    public function index(OrderListRequest $request): AnonymousResourceCollection
    {
        return AdminOrderResource::collection($this->orders->search($request->validated(), $request->perPage(), $request->page()));
    }

    public function show(int $order): AdminOrderResource
    {
        return new AdminOrderResource($this->orders->findOrFail($order));
    }

    public function confirm(int $order): AdminOrderResource
    {
        return new AdminOrderResource($this->service->confirm($order));
    }

    public function ready(int $order): AdminOrderResource
    {
        return new AdminOrderResource($this->service->ready($order));
    }

    public function deliver(DeliverOrderRequest $request, int $order): AdminOrderResource
    {
        return new AdminOrderResource($this->service->deliver($order, $request->validated('method')));
    }

    public function cancel(ReasonRequest $request, int $order): AdminOrderResource
    {
        return new AdminOrderResource($this->service->cancel($order, $request->validated('reason')));
    }
}
