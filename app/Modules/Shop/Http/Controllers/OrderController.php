<?php

namespace App\Modules\Shop\Http\Controllers;

use App\Modules\Shop\Http\Requests\OrderListRequest;
use App\Modules\Shop\Http\Requests\PlaceOrderRequest;
use App\Modules\Shop\Http\Resources\OrderResource;
use App\Modules\Shop\Repositories\OrderRepository;
use App\Modules\Shop\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F14 — the signed-in user's own orders. Another user's order is a 404. */
class OrderController
{
    public function __construct(
        private readonly OrderService $service,
        private readonly OrderRepository $orders,
    ) {}

    public function index(OrderListRequest $request): AnonymousResourceCollection
    {
        return OrderResource::collection($this->orders->forUser(
            $request->user(),
            $request->validated('status'),
            $request->perPage(),
            $request->page(),
        ));
    }

    public function store(PlaceOrderRequest $request): JsonResponse
    {
        return (new OrderResource($this->service->place($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $order): OrderResource
    {
        return new OrderResource($this->orders->findForUserOrFail($request->user(), $order));
    }

    public function cancel(Request $request, int $order): OrderResource
    {
        return new OrderResource($this->service->cancelByOwner($this->orders->findForUserOrFail($request->user(), $order)));
    }
}
