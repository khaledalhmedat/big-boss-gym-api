<?php

namespace App\Modules\Shop\Repositories;

use App\Modules\Core\Models\User;
use App\Modules\Shop\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** Store orders: the customer's own (F14) and the admin's queue (F16). */
class OrderRepository
{
    public const DETAIL_WITH = ['lines.variant.product:id,name,image_path', 'history', 'user:id,name,phone'];

    /** The customer's orders, newest first, without lines. */
    public function forUser(User $user, ?string $status, int $perPage, int $page): LengthAwarePaginator
    {
        return Order::query()
            ->where('user_id', $user->id)
            ->when($status, fn (Builder $q, string $s) => $q->where('status', $s))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    /** Someone else's order is a 404. */
    public function findForUserOrFail(User $user, int $id): Order
    {
        return Order::query()->with(self::DETAIL_WITH)->where('user_id', $user->id)->findOrFail($id);
    }

    /**
     * Admin list: q = order number or customer name; from/to = creation day.
     *
     * @param  array{status?: ?string, q?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function search(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return Order::query()
            ->with('user:id,name,phone')
            ->when($filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($filters['q'] ?? null, fn (Builder $q, string $search) => $q->where(fn (Builder $w) => $w
                ->where('no', 'like', "%{$search}%")
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"))))
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->whereDate('created_at', '<=', $to))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findOrFail(int $id, bool $lock = false): Order
    {
        return Order::query()
            ->with(self::DETAIL_WITH)
            ->when($lock, fn (Builder $q) => $q->lockForUpdate())
            ->findOrFail($id);
    }
}
