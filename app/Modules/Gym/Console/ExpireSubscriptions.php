<?php

namespace App\Modules\Gym\Console;

use App\Modules\Gym\Repositories\SubscriptionRepository;
use App\Support\Time\GymClock;
use Illuminate\Console\Command;

/** F04 — runs every day: subscriptions whose end_date has passed become "expired". */
class ExpireSubscriptions extends Command
{
    protected $signature = 'subscriptions:expire';

    protected $description = 'Mark subscriptions whose end date has passed as expired';

    public function handle(SubscriptionRepository $subscriptions): int
    {
        $count = $subscriptions->expireEndedBefore(GymClock::today());
        $this->info("Expired {$count} subscription(s).");

        return self::SUCCESS;
    }
}
