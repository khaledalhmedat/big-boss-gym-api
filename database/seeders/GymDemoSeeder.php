<?php

namespace Database\Seeders;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Enums\AppointmentStatus;
use App\Modules\Gym\Enums\SubscriptionStatus;
use App\Modules\Gym\Enums\TaskStatus;
use App\Modules\Gym\Models\Appointment;
use App\Modules\Gym\Models\Attendance;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\Payment;
use App\Modules\Gym\Models\Plan;
use App\Modules\Gym\Models\Subscription;
use App\Modules\Gym\Models\Task;
use App\Support\Time\GymClock;
use Illuminate\Database\Seeder;

/**
 * Demo data for F04–F06 and F18: plans, players with an active, an unpaid and an
 * expired subscription, today's attendance, an appointment and a task.
 * Runs after DemoUsersSeeder. Safe to run twice.
 */
class GymDemoSeeder extends Seeder
{
    public function run(): void
    {
        $plans = collect([
            ['name' => 'Monthly', 'months' => 1, 'price' => '125000.00'],
            ['name' => '3 months', 'months' => 3, 'price' => '330000.00'],
            ['name' => '6 months', 'months' => 6, 'price' => '600000.00'],
        ])->map(fn ($plan) => Plan::query()->firstOrCreate(['name' => $plan['name']], $plan));

        $admin = User::query()->where('role', 'admin')->orderBy('id')->first();
        $coach = User::query()->where('phone', '0911111111')->first();
        $today = GymClock::now();

        $active = Member::query()->where('phone', '0922222222')->first();
        $unpaid = Member::query()->where('phone', '0944444444')->first();
        $expired = Member::query()->firstOrCreate(['phone' => '0966666666'], [
            'name' => 'Expired Player',
            'coach_id' => $coach?->id,
            'join_date' => $today->subMonths(5)->toDateString(),
        ]);

        // [player, plan, start, paid]
        $subscriptions = [
            [$active, $plans[1], $today->subMonth(), $plans[1]->price],
            [$unpaid, $plans[0], $today, '50000.00'],
            [$expired, $plans[0], $today->subMonths(3), $plans[0]->price],
        ];

        foreach ($subscriptions as [$player, $plan, $start, $paid]) {
            if ($player === null || $player->subscriptions()->exists()) {
                continue;
            }

            $subscription = Subscription::query()->create([
                'member_id' => $player->id,
                'plan_id' => $plan->id,
                'start_date' => $start->toDateString(),
                'end_date' => $start->addMonthsNoOverflow($plan->months)->toDateString(),
                'price' => $plan->price,
                'paid' => $paid,
                'status' => SubscriptionStatus::PendingPayment,
                'created_by' => $admin?->id,
            ]);
            $subscription->update(['status' => $subscription->computeStatus()]);

            $payment = Payment::query()->create([
                'subscription_id' => $subscription->id,
                'member_id' => $player->id,
                'service' => $plan->name,
                'total' => $plan->price,
                'amount' => $paid,
                'remaining' => bcsub($plan->price, $paid, 2),
                'method' => 'cash',
                'paid_on' => $start->toDateString(),
                'processed_by' => $admin?->id,
            ]);
            $payment->update(['no' => sprintf('PAY-%06d', $payment->id)]);
        }

        if ($active !== null && $coach !== null) {
            Attendance::query()->firstOrCreate(
                ['member_id' => $active->id, 'date' => $today->toDateString()],
                ['time' => '09:15:00', 'recorded_by' => $coach->id],
            );

            Appointment::query()->firstOrCreate(
                ['member_id' => $active->id, 'trainer_id' => $coach->id, 'date' => $today->addDays(2)->toDateString()],
                ['time' => '17:30:00', 'type' => 'assessment', 'status' => AppointmentStatus::Scheduled, 'created_by' => $admin?->id],
            );

            Task::query()->firstOrCreate(
                ['title' => 'Call the unpaid player about the balance'],
                ['assignee_id' => $coach->id, 'member_id' => $unpaid?->id, 'priority' => 'high', 'status' => TaskStatus::New,
                    'due_date' => $today->addDay()->toDateString(), 'created_by' => $admin?->id],
            );
        }
    }
}
