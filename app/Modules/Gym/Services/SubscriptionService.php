<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Enums\PaymentMethod;
use App\Modules\Gym\Enums\SubscriptionStatus;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\Payment;
use App\Modules\Gym\Models\Plan;
use App\Modules\Gym\Models\Subscription;
use App\Modules\Gym\Repositories\PaymentRepository;
use App\Modules\Gym\Repositories\SubscriptionRepository;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use App\Support\Money;
use App\Support\Time\GymClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * F04 — subscriptions and their payments.
 *
 * Rules from the spec:
 * - status: expired after end_date, else active when paid >= price, else pending_payment.
 * - end_date = start_date + plan months.
 * - A renewal starts the day after the running subscription ends, otherwise today.
 * - Paying more than what remains → 422 over_payment.
 * - Every money change runs in one transaction; payments are never deleted.
 */
class SubscriptionService
{
    public function __construct(
        private readonly SubscriptionRepository $subscriptions,
        private readonly PaymentRepository $payments,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{0: Subscription, 1: ?Payment} */
    public function create(Member $player, Plan $plan, string $startDate, string $paidAmount, PaymentMethod $method): array
    {
        return $this->start($player, $plan, $startDate, $paidAmount, $method, 'subscription.created');
    }

    /** @return array{0: Subscription, 1: ?Payment} */
    public function renew(Member $player, Plan $plan, string $paidAmount, PaymentMethod $method): array
    {
        $today = GymClock::today();
        $running = $this->subscriptions->runningFor($player, $today);
        $startDate = $running ? $running->end_date->addDay()->toDateString() : $today;

        return $this->start($player, $plan, $startDate, $paidAmount, $method, 'subscription.renewed');
    }

    /** @return array{0: Payment, 1: Subscription} */
    public function addPayment(Subscription $subscription, string $amount, PaymentMethod $method): array
    {
        return DB::transaction(function () use ($subscription, $amount, $method) {
            $subscription = $this->subscriptions->lock($subscription);
            $payment = $this->recordPayment($subscription, Money::of($amount), $method);

            return [$payment, $subscription];
        });
    }

    /** $status is "active" (back to the computed status) or "expired" (stop it now). */
    public function changeStatus(Subscription $subscription, string $status): Subscription
    {
        if ($status === SubscriptionStatus::Expired->value) {
            $subscription->status = SubscriptionStatus::Expired;
        } else {
            $computed = $subscription->computeStatus();

            if ($computed === SubscriptionStatus::Expired) {
                // Its end date has passed: it cannot become active again. Renew instead.
                throw ApiException::of(ErrorCode::Conflict);
            }

            $subscription->status = $computed;
        }

        if ($subscription->isDirty('status')) {
            DB::transaction(function () use ($subscription) {
                $this->subscriptions->save($subscription);
                $this->audit->log('subscription.status_changed', $subscription->member, [
                    'subscription_id' => $subscription->id,
                    'status' => $subscription->status->value,
                ]);
            });
        }

        return $subscription;
    }

    /** For GET /players/{id}/subscription-status. */
    public function statusOf(Member $player): array
    {
        $current = $player->loadMissing('currentSubscription')->currentSubscription;

        return [
            'status' => $current?->status->value,
            'end_date' => $current?->end_date->toDateString(),
            'days_left' => $current?->daysLeft(),
        ];
    }

    /** @return array{0: Subscription, 1: ?Payment} */
    private function start(Member $player, Plan $plan, string $startDate, string $paidAmount, PaymentMethod $method, string $action): array
    {
        $paidAmount = Money::of($paidAmount);

        if (bccomp($paidAmount, $plan->price, 2) > 0) {
            throw ApiException::forField(ErrorCode::OverPayment, 'paid_amount');
        }

        return DB::transaction(function () use ($player, $plan, $startDate, $paidAmount, $method, $action) {
            $subscription = $this->subscriptions->create([
                'member_id' => $player->id,
                'plan_id' => $plan->id,
                'start_date' => $startDate,
                'end_date' => CarbonImmutable::parse($startDate)->addMonthsNoOverflow($plan->months)->toDateString(),
                'price' => $plan->price,
                'paid' => '0.00',
                'status' => SubscriptionStatus::PendingPayment,
                'created_by' => auth()->id(),
            ]);
            $subscription->setRelation('member', $player)->setRelation('plan', $plan);

            $payment = null;

            if (bccomp($paidAmount, '0', 2) > 0) {
                $payment = $this->recordPayment($subscription, $paidAmount, $method);
            } else {
                $subscription->status = $subscription->computeStatus();
                $this->subscriptions->save($subscription);
            }

            $this->audit->log($action, $player, [
                'subscription_id' => $subscription->id,
                'plan' => $plan->name,
                'start_date' => $startDate,
            ]);

            return [$subscription, $payment];
        });
    }

    /** Must run inside a transaction, with the subscription row locked or just created. */
    private function recordPayment(Subscription $subscription, string $amount, PaymentMethod $method): Payment
    {
        if (bccomp($amount, $subscription->remaining(), 2) > 0) {
            throw ApiException::forField(ErrorCode::OverPayment, 'amount');
        }

        $paidAfter = bcadd($subscription->paid, $amount, 2);

        $payment = $this->payments->create([
            'subscription_id' => $subscription->id,
            'member_id' => $subscription->member_id,
            'service' => $subscription->plan->name,
            'total' => $subscription->price,
            'amount' => $amount,
            'remaining' => bcsub($subscription->price, $paidAfter, 2),
            'method' => $method,
            'paid_on' => GymClock::today(),
            'processed_by' => auth()->id(),
            'status' => 'completed',
        ]);

        $subscription->paid = $paidAfter;

        // A subscription stopped by hand stays expired even if it is paid later.
        if ($subscription->status !== SubscriptionStatus::Expired) {
            $subscription->status = $subscription->computeStatus();
        }

        $this->subscriptions->save($subscription);

        $this->audit->log('payment.recorded', $subscription->member, [
            'subscription_id' => $subscription->id,
            'amount' => $amount,
            'method' => $method->value,
        ], ref: $payment->no);

        return $payment;
    }
}
