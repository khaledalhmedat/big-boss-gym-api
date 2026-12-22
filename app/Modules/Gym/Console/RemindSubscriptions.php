<?php

namespace App\Modules\Gym\Console;

use App\Modules\Core\Services\NotificationService;
use App\Modules\Gym\Enums\SubscriptionStatus;
use App\Modules\Gym\Models\Subscription;
use App\Support\Time\GymClock;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * F12 — runs every morning: reminds players 7 days and 3 days before their subscription
 * ends, on the last day, and the day after it ended. Each reminder is sent once
 * (subscription_reminders), and only for the player's newest subscription — someone who
 * already renewed is not reminded.
 */
class RemindSubscriptions extends Command
{
    protected $signature = 'subscriptions:remind';

    protected $description = 'Send subscription expiry reminders (7 days, 3 days, last day, day after)';

    /** reminder kind => days from today to end_date */
    private const KINDS = ['7_days' => 7, '3_days' => 3, 'last_day' => 0, 'ended' => -1];

    public function handle(NotificationService $notifications): int
    {
        $today = GymClock::now();
        $sent = 0;

        foreach (self::KINDS as $kind => $days) {
            $subscriptions = Subscription::query()
                ->with('member.user')
                ->whereDate('end_date', $today->addDays($days)->toDateString())
                // A subscription stopped by hand gets no "it is ending" reminders.
                ->when($days >= 0, fn (Builder $q) => $q->where('status', '!=', SubscriptionStatus::Expired))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')
                    ->from('subscriptions as newer')
                    ->whereColumn('newer.member_id', 'subscriptions.member_id')
                    ->whereColumn('newer.end_date', '>', 'subscriptions.end_date'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')
                    ->from('subscription_reminders')
                    ->whereColumn('subscription_reminders.subscription_id', 'subscriptions.id')
                    ->where('subscription_reminders.kind', $kind))
                ->get();

            foreach ($subscriptions as $subscription) {
                $user = $subscription->member->user;

                if ($user === null) {
                    continue;
                }

                try {
                    DB::transaction(function () use ($subscription, $kind, $days, $user, $notifications) {
                        DB::table('subscription_reminders')->insert(['subscription_id' => $subscription->id, 'kind' => $kind, 'created_at' => now()]);

                        $notifications->send(
                            $user,
                            'subscription_expiring',
                            NotificationService::text('subscription_expiring_title'),
                            NotificationService::text("subscription_expiring_{$kind}", ['date' => $subscription->end_date->toDateString()]),
                            ['subscription_id' => $subscription->id, 'days_left' => $days],
                        );
                    });
                    $sent++;
                } catch (UniqueConstraintViolationException) {
                    // Already sent by a parallel run.
                }
            }
        }

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
