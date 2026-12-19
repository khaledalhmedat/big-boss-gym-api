<?php

namespace App\Modules\Gym\Http\Controllers;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Gym\Enums\PaymentMethod;
use App\Modules\Gym\Http\Requests\Subscriptions\ListPaymentsRequest;
use App\Modules\Gym\Http\Requests\Subscriptions\ListSubscriptionsRequest;
use App\Modules\Gym\Http\Requests\Subscriptions\StorePaymentRequest;
use App\Modules\Gym\Http\Requests\Subscriptions\StoreSubscriptionRequest;
use App\Modules\Gym\Http\Requests\Subscriptions\UpdateSubscriptionStatusRequest;
use App\Modules\Gym\Http\Resources\PaymentResource;
use App\Modules\Gym\Http\Resources\SubscriptionResource;
use App\Modules\Gym\Repositories\PaymentRepository;
use App\Modules\Gym\Repositories\PlanRepository;
use App\Modules\Gym\Repositories\PlayerRepository;
use App\Modules\Gym\Repositories\SubscriptionRepository;
use App\Modules\Gym\Services\SubscriptionService;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use App\Support\Http\Requests\PageRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** F04 — subscriptions and payments. See routes for who can call what. */
class SubscriptionController
{
    public function __construct(
        private readonly SubscriptionService $service,
        private readonly SubscriptionRepository $subscriptions,
        private readonly PaymentRepository $payments,
        private readonly PlanRepository $plans,
        private readonly PlayerRepository $players,
    ) {}

    public function index(ListSubscriptionsRequest $request): AnonymousResourceCollection
    {
        $list = $this->subscriptions->paginate(
            $request->validated('q'),
            $request->validated('status'),
            $request->validated('player_id') ? (int) $request->validated('player_id') : null,
            $request->perPage(),
            $request->page(),
        );

        return SubscriptionResource::collection($list);
    }

    public function store(StoreSubscriptionRequest $request): JsonResponse
    {
        [$subscription] = $this->service->create(
            $this->players->findOrFail((int) $request->validated('player_id')),
            $this->plans->findOrFail((int) $request->validated('plan_id')),
            $request->validated('start_date'),
            (string) $request->validated('paid_amount'),
            PaymentMethod::from($request->validated('method')),
        );

        return (new SubscriptionResource($subscription))->response()->setStatusCode(201);
    }

    public function renew(StoreSubscriptionRequest $request): JsonResponse
    {
        [$subscription, $payment] = $this->service->renew(
            $this->players->findOrFail((int) $request->validated('player_id')),
            $this->plans->findOrFail((int) $request->validated('plan_id')),
            (string) $request->validated('paid_amount'),
            PaymentMethod::from($request->validated('method')),
        );

        return response()->json(['data' => [
            'subscription' => new SubscriptionResource($subscription),
            'payment' => $payment ? new PaymentResource($payment) : null,
        ]], 201);
    }

    public function updateStatus(UpdateSubscriptionStatusRequest $request, int $subscription): SubscriptionResource
    {
        $updated = $this->service->changeStatus($this->subscriptions->findOrFail($subscription), $request->validated('status'));

        return new SubscriptionResource($updated);
    }

    public function addPayment(StorePaymentRequest $request, int $subscription): JsonResponse
    {
        [$payment, $updated] = $this->service->addPayment(
            $this->subscriptions->findOrFail($subscription),
            (string) $request->validated('amount'),
            PaymentMethod::from($request->validated('method')),
        );

        return response()->json(['data' => [
            'payment' => new PaymentResource($payment),
            'subscription' => new SubscriptionResource($updated),
        ]], 201);
    }

    /** GET /players/{id}/subscriptions — coaches get it without amounts. */
    public function forPlayer(PageRequest $request, int $player): AnonymousResourceCollection
    {
        $member = $this->players->findOrFail($player);
        $list = $this->subscriptions->paginate(null, null, $member->id, $request->perPage(), $request->page());

        return SubscriptionResource::collection($list);
    }

    /** GET /players/{id}/subscription-status — a player may only ask about themselves. */
    public function statusForPlayer(Request $request, int $player): JsonResponse
    {
        $member = $this->players->findOrFail($player);
        $user = $request->user();

        if ($user->hasRole(UserRole::Player) && $member->user_id !== $user->id) {
            throw ApiException::of(ErrorCode::Forbidden);
        }

        return response()->json(['data' => $this->service->statusOf($member)]);
    }

    public function payments(ListPaymentsRequest $request): AnonymousResourceCollection
    {
        return PaymentResource::collection($this->payments->paginate($request->validated(), $request->perPage(), $request->page()));
    }

    public function paymentsForPlayer(ListPaymentsRequest $request, int $player): AnonymousResourceCollection
    {
        $member = $this->players->findOrFail($player);

        return PaymentResource::collection(
            $this->payments->paginate(['player_id' => $member->id], $request->perPage(), $request->page()),
        );
    }
}
