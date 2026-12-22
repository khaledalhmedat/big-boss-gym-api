<?php

namespace App\Modules\Shop\Services;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\NotificationService;
use App\Modules\Shop\Enums\Bucket;
use App\Modules\Shop\Enums\DeliveryMethod;
use App\Modules\Shop\Enums\MovementType;
use App\Modules\Shop\Enums\OrderStatus;
use App\Modules\Shop\Models\Address;
use App\Modules\Shop\Models\Order;
use App\Modules\Shop\Models\OrderHistory;
use App\Modules\Shop\Models\OrderLine;
use App\Modules\Shop\Models\ShopSetting;
use App\Modules\Shop\Repositories\OrderRepository;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * F14 + F16 — store orders, from the customer's cart to delivery.
 *
 *   pending → confirmed → ready → delivered        (cancel from pending, confirmed or ready)
 *
 * - Placing an order only checks stock; nothing is reserved yet. Prices, currency and rate are frozen.
 * - Confirming reserves every line (order_reserve movements), or fails with 422 insufficient_stock
 *   and changes nothing.
 * - Delivering releases the reservation and creates the sale (order_id set), which takes the stock.
 * - Cancelling a confirmed/ready order releases its reservation.
 * - Every status change adds a history row and notifies the owner (order_status), except when the
 *   owner cancels the order themselves. A new order notifies the admins (order_created).
 * - Any other transition → 409 conflict.
 */
class OrderService
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly CartService $cart,
        private readonly StockLedger $ledger,
        private readonly SaleService $sales,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    // ---- Customer (F14) -------------------------------------------------------

    public function place(User $user, array $data): Order
    {
        $order = DB::transaction(function () use ($user, $data) {
            $currency = $data['currency'];
            $rate = ShopSetting::current()->default_rate;
            $variants = $this->cart->variants($data['items']);

            foreach ($data['items'] as $i => $item) {
                $variant = $variants[(int) $item['variant_id']];

                if (! CartService::onSale($variant)) {
                    throw ApiException::forField(ErrorCode::ValidationFailed, "items.{$i}.variant_id", __('errors.variant_not_on_sale'));
                }
                if ((int) $item['qty'] > $variant->available()) {
                    throw ApiException::of(ErrorCode::InsufficientStock, ["items.{$i}.qty" => [$variant->label().': '.__('errors.insufficient_stock')]]);
                }
            }

            $delivery = DeliveryMethod::from($data['delivery_method']);
            $address = $delivery === DeliveryMethod::Delivery
                ? Address::query()->where('user_id', $user->id)->findOrFail($data['address_id'])->snapshot()
                : null;

            $lines = collect($data['items'])->map(function ($item) use ($variants, $currency, $rate) {
                $unitPrice = CartService::unitPrice($variants[(int) $item['variant_id']], $currency, $rate);

                return [
                    'variant_id' => (int) $item['variant_id'],
                    'qty' => (int) $item['qty'],
                    'unit_price' => $unitPrice,
                    'line_total' => Money::mul((string) $item['qty'], $unitPrice),
                ];
            });

            $order = Order::query()->create([
                'user_id' => $user->id,
                'status' => OrderStatus::Pending,
                'delivery_method' => $delivery,
                'payment_method' => $data['payment_method'],
                'address' => $address,
                'currency' => $currency,
                'rate' => $rate,
                'total' => $lines->reduce(fn (string $sum, array $line) => bcadd($sum, $line['line_total'], 2), '0.00'),
                'note' => $data['note'] ?? null,
            ]);
            $order->update(['no' => sprintf('ORD-%06d', $order->id)]);

            foreach ($lines as $line) {
                OrderLine::query()->create(['order_id' => $order->id] + $line);
            }

            $this->addHistory($order, OrderStatus::Pending);
            $this->audit->log('shop.order_placed', $order, ['total' => $order->total, 'currency' => $currency], ref: $order->no);

            return $order;
        });

        $this->notifyAdmins($order->load('user:id,name'));

        return $this->orders->findOrFail($order->id);
    }

    /** The owner may cancel only while the order is pending. */
    public function cancelByOwner(Order $order): Order
    {
        DB::transaction(function () use ($order) {
            $order = $this->orders->findOrFail($order->id, lock: true);

            if ($order->status !== OrderStatus::Pending) {
                throw ApiException::of(ErrorCode::Conflict);
            }

            $this->moveTo($order, OrderStatus::Cancelled);
        });

        return $this->orders->findOrFail($order->id);
    }

    // ---- Admin (F16) ----------------------------------------------------------

    /** Reserves every line; not enough stock for any line → 422 and nothing changes. */
    public function confirm(int $id): Order
    {
        return $this->adminStep($id, OrderStatus::Confirmed, function (Order $order) {
            $variants = $this->ledger->lock($order->lines->pluck('variant_id'));

            foreach ($order->lines->values() as $i => $line) {
                $variant = $variants[$line->variant_id];
                if ($line->qty > $variant->available()) {
                    throw ApiException::of(ErrorCode::InsufficientStock, ["lines.{$i}.qty" => [$variant->label().': '.__('errors.insufficient_stock')]]);
                }
            }

            foreach ($order->lines as $line) {
                $this->ledger->move($variants[$line->variant_id], MovementType::OrderReserve, Bucket::Reserved, $line->qty,
                    docType: 'order', docId: $order->id, docNo: $order->no);
                $line->update(['reserved_qty' => $line->qty]);
            }
        });
    }

    public function ready(int $id): Order
    {
        return $this->adminStep($id, OrderStatus::Ready);
    }

    /**
     * Cash on delivery: releases the reservation and records the sale in the order's currency,
     * rate and prices. $method is how the customer actually paid (cash | card | transfer).
     */
    public function deliver(int $id, string $method): Order
    {
        return $this->adminStep($id, OrderStatus::Delivered, function (Order $order) use ($method) {
            $this->release($order);

            $sale = $this->sales->create([
                'currency' => $order->currency->value,
                'rate' => $order->rate,
                'method' => $method,
                'note' => $order->no,
                'lines' => $order->lines->map(fn (OrderLine $line) => [
                    'variant_id' => $line->variant_id,
                    'qty' => $line->qty,
                    'unit_price' => $line->unit_price,
                ])->all(),
            ], $order->id);

            return ['sale_id' => $sale->id];
        });
    }

    public function cancel(int $id, ?string $reason): Order
    {
        $reason = InventoryService::requireReason($reason);

        return $this->adminStep($id, OrderStatus::Cancelled, function (Order $order) use ($reason) {
            $this->release($order, $reason);

            return ['cancel_reason' => $reason];
        }, note: $reason);
    }

    // ---- Internals ------------------------------------------------------------

    /**
     * Locks the order, checks the transition, runs $work (which may return extra columns),
     * records the change, then notifies the owner once the transaction has committed.
     */
    private function adminStep(int $id, OrderStatus $to, ?callable $work = null, ?string $note = null): Order
    {
        $order = DB::transaction(function () use ($id, $to, $work, $note) {
            $order = $this->orders->findOrFail($id, lock: true);

            if (! $order->status->canMoveTo($to)) {
                throw ApiException::of(ErrorCode::Conflict);
            }

            $extra = $work ? ($work($order) ?? []) : [];
            $this->moveTo($order, $to, $note, $extra);

            return $order;
        });

        $this->notifyOwner($order);

        return $this->orders->findOrFail($order->id);
    }

    private function moveTo(Order $order, OrderStatus $to, ?string $note = null, array $extra = []): void
    {
        $from = $order->status;
        $order->update(['status' => $to] + $extra);
        $this->addHistory($order, $to, $note);
        $this->audit->log('shop.order_'.$to->value, $order, ['from' => $from->value] + $extra, ref: $order->no);
    }

    private function addHistory(Order $order, OrderStatus $status, ?string $note = null): void
    {
        OrderHistory::query()->create([
            'order_id' => $order->id,
            'status' => $status,
            'note' => $note,
            'changed_by' => auth()->id(),
        ]);
    }

    /** Gives back whatever the order still holds in reserved stock. */
    private function release(Order $order, ?string $note = null): void
    {
        $lines = $order->lines->where('reserved_qty', '>', 0);
        if ($lines->isEmpty()) {
            return;
        }

        $variants = $this->ledger->lock($lines->pluck('variant_id'));

        foreach ($lines as $line) {
            $this->ledger->move($variants[$line->variant_id], MovementType::OrderRelease, Bucket::Reserved, -$line->reserved_qty,
                docType: 'order', docId: $order->id, docNo: $order->no, note: $note);
            $line->update(['reserved_qty' => 0]);
        }
    }

    private function notifyAdmins(Order $order): void
    {
        $admins = User::query()->where('role', UserRole::Admin)->where('status', UserStatus::Active)->get();

        $this->notifications->send(
            $admins,
            'order_created',
            NotificationService::text('order_created_title'),
            NotificationService::text('order_created_body', [
                'customer' => $order->user->name,
                'no' => $order->no,
                'total' => $order->total,
                'currency' => $order->currency->value,
            ]),
            ['order_id' => $order->id],
        );
    }

    private function notifyOwner(Order $order): void
    {
        // The full user (the order only loads id/name/phone), so the service can check the account status.
        $this->notifications->send(
            User::query()->findOrFail($order->user_id),
            'order_status',
            NotificationService::text('order_status_title'),
            NotificationService::text('order_status_'.$order->status->value, [
                'no' => $order->no,
                'reason' => (string) $order->cancel_reason,
            ]),
            ['order_id' => $order->id, 'status' => $order->status->value],
        );
    }
}
