<?php

namespace App\Modules\Core\Repositories;

use App\Modules\Core\Models\Notification;
use App\Modules\Core\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class NotificationRepository
{
    /** The user's notifications, newest first; only unread ones when $unreadOnly. */
    public function forUser(User $user, bool $unreadOnly, int $perPage, int $page): LengthAwarePaginator
    {
        return Notification::query()
            ->where('user_id', $user->id)
            ->when($unreadOnly, fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function unreadCount(User $user): int
    {
        return Notification::query()->where('user_id', $user->id)->whereNull('read_at')->count();
    }

    /** Only the user's own notification: anyone else's is "not found". */
    public function findForUserOrFail(User $user, int $id): Notification
    {
        return Notification::query()->where('user_id', $user->id)->findOrFail($id);
    }

    public function markRead(Notification $notification): Notification
    {
        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return $notification;
    }

    public function markAllRead(User $user): void
    {
        Notification::query()->where('user_id', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function create(array $data): Notification
    {
        return Notification::query()->create($data);
    }
}
