<?php

namespace App\Modules\Core\Jobs;

use App\Modules\Core\Models\Notification;
use App\Support\Push\FcmClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Pushes one saved notification to all of its user's devices.
 * Tokens that FCM rejects are deleted from device_tokens.
 * Runs on the queue: `php artisan queue:work` must be running.
 */
class SendPushNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(public readonly int $notificationId) {}

    public function handle(FcmClient $fcm): void
    {
        if (! $fcm->isConfigured()) {
            return;
        }

        $notification = Notification::query()->with('user.deviceTokens')->find($this->notificationId);

        if ($notification === null) {
            return;
        }

        $data = ($notification->data ?? []) + ['type' => $notification->type, 'notification_id' => $notification->id];

        foreach ($notification->user->deviceTokens as $device) {
            if ($fcm->send($device->token, $notification->title, $notification->body, $data) === FcmClient::INVALID_TOKEN) {
                $device->delete();
            }
        }
    }
}
