<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Enums\SubscriptionStatus;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\Subscription;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class SubscriptionRepository
{
    private function subscriptions(): Builder
    {
        return Subscription::query()->with(['member:id,name', 'plan:id,name,months']);
    }

    public function paginate(?string $search, ?string $status, ?int $playerId, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->subscriptions()
            ->when($search, fn (Builder $q, string $search) => $q->whereHas('member', fn (Builder $m) => $m
                ->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->when($status, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($playerId, fn (Builder $q, int $playerId) => $q->where('member_id', $playerId))
            ->orderByDesc('end_date')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    /** All of a player's subscriptions, newest first. */
    public function allFor(int $memberId): Collection
    {
        return Subscription::query()
            ->with('plan:id,name,months')
            ->where('member_id', $memberId)
            ->orderByDesc('end_date')
            ->orderByDesc('id')
            ->get();
    }

    public function findOrFail(int $id): Subscription
    {
        return $this->subscriptions()->findOrFail($id);
    }

    /** Re-reads the row with a lock, so two payments on it run one after the other. */
    public function lock(Subscription $subscription): Subscription
    {
        return $this->subscriptions()->lockForUpdate()->findOrFail($subscription->id);
    }

    /** The subscription a renewal continues from: not expired and not ended yet. */
    public function runningFor(Member $player, string $today): ?Subscription
    {
        return Subscription::query()
            ->where('member_id', $player->id)
            ->where('status', '!=', SubscriptionStatus::Expired)
            ->whereDate('end_date', '>=', $today)
            ->orderByDesc('end_date')
            ->first();
    }

    public function create(array $data): Subscription
    {
        return Subscription::query()->create($data);
    }

    public function save(Subscription $subscription): void
    {
        $subscription->save();
    }

    /** Used by the daily subscriptions:expire command. Returns how many expired. */
    public function expireEndedBefore(string $today): int
    {
        return Subscription::query()
            ->where('status', '!=', SubscriptionStatus::Expired)
            ->whereDate('end_date', '<', $today)
            ->update(['status' => SubscriptionStatus::Expired, 'updated_at' => now()]);
    }
}
