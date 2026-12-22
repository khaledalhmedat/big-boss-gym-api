<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Jobs\SendPushNotification;
use App\Modules\Core\Models\User;
use App\Modules\Core\Repositories\NotificationRepository;
use Illuminate\Support\Collection;

/**
 * F12 — saves a notification for each user, then queues the push to their devices.
 * Used by every feature that notifies someone (appointments, programs, requests,
 * subscription reminders, broadcasts, and the shop later).
 */
class NotificationService
{
    public function __construct(private readonly NotificationRepository $notifications) {}

    /**
     * @param  User|iterable<User>  $users  disabled or not-yet-activated accounts are skipped
     * @param  array<string, mixed>  $data  what the app needs to open the target (ids...)
     * @return int how many users were notified
     */
    public function send(User|iterable $users, string $type, string $title, string $body, array $data = []): int
    {
        $recipients = Collection::wrap($users instanceof User ? [$users] : $users)
            ->filter(fn (User $user) => $user->status === UserStatus::Active)
            ->unique('id');

        foreach ($recipients as $user) {
            $notification = $this->notifications->create([
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => $data,
            ]);

            SendPushNotification::dispatch($notification->id)->afterCommit();
        }

        return $recipients->count();
    }

    /** A notification text from lang/{locale}/notifications.php (Arabic by default). */
    public static function text(string $key, array $replace = []): string
    {
        return __('notifications.'.$key, $replace, config('api.notifications.locale'));
    }
}
