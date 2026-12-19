<?php

namespace Database\Seeders;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Enums\AppointmentStatus;
use App\Modules\Gym\Enums\SubscriptionStatus;
use App\Modules\Gym\Enums\TaskStatus;
use App\Modules\Gym\Models\Appointment;
use App\Modules\Gym\Models\Attendance;
use App\Modules\Gym\Models\Exercise;
use App\Modules\Gym\Models\Measurement;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\MemberTrainingProgram;
use App\Modules\Gym\Models\Payment;
use App\Modules\Gym\Models\Performance;
use App\Modules\Gym\Models\Plan;
use App\Modules\Gym\Models\Subscription;
use App\Modules\Gym\Models\Task;
use App\Modules\Gym\Models\TrainingDay;
use App\Modules\Gym\Models\TrainingDayExercise;
use App\Modules\Gym\Models\TrainingProgram;
use App\Modules\Gym\Services\WorkoutService;
use App\Support\Time\GymClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Demo data for F04–F09 and F18: plans, players with an active, an unpaid and an
 * expired subscription, today's attendance, an appointment, a task, measurements,
 * an exercise library, a program assigned to the demo player and one workout.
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

        $this->training($active, $coach, $admin, $today);
    }

    private function training(?Member $player, ?User $coach, ?User $admin, CarbonImmutable $today): void
    {
        if ($player === null || TrainingProgram::query()->exists()) {
            return;
        }

        $exercises = collect([
            ['name' => 'Bench press', 'primary_muscle' => 'chest', 'secondary_muscles' => ['triceps', 'shoulders'], 'type' => 'strength', 'equipment' => 'barbell'],
            ['name' => 'Squat', 'primary_muscle' => 'legs', 'secondary_muscles' => ['glutes'], 'type' => 'strength', 'equipment' => 'barbell'],
            ['name' => 'Deadlift', 'primary_muscle' => 'back', 'secondary_muscles' => ['legs'], 'type' => 'strength', 'equipment' => 'barbell'],
            ['name' => 'Pull-up', 'primary_muscle' => 'back', 'secondary_muscles' => ['biceps'], 'type' => 'strength', 'equipment' => 'bodyweight'],
            ['name' => 'Shoulder press', 'primary_muscle' => 'shoulders', 'secondary_muscles' => ['triceps'], 'type' => 'strength', 'equipment' => 'dumbbell'],
        ])->mapWithKeys(fn ($e) => [$e['name'] => Exercise::query()->create($e)]);

        $program = TrainingProgram::query()->create([
            'name' => 'Beginner strength', 'description' => 'Two full-body days a week', 'goal' => 'strength', 'level' => 'beginner', 'weeks' => 8,
        ]);

        $days = ['Day A' => ['Bench press', 'Squat', 'Pull-up'], 'Day B' => ['Deadlift', 'Shoulder press']];
        $firstDay = null;

        foreach (array_keys($days) as $i => $dayName) {
            $day = TrainingDay::query()->create(['training_program_id' => $program->id, 'name' => $dayName, 'sort_order' => $i + 1]);
            $firstDay ??= $day;

            foreach ($days[$dayName] as $j => $exerciseName) {
                TrainingDayExercise::query()->create([
                    'training_program_day_id' => $day->id, 'exercise_id' => $exercises[$exerciseName]->id,
                    'sort_order' => $j + 1, 'sets' => 3, 'reps' => '8-12', 'rest_seconds' => 90,
                ]);
            }
        }

        MemberTrainingProgram::query()->create([
            'member_id' => $player->id, 'training_program_id' => $program->id,
            'start_date' => $today->subWeeks(2)->toDateString(), 'active' => true, 'assigned_by' => $coach?->id,
        ]);

        Measurement::query()->create(['member_id' => $player->id, 'date' => $today->subMonth()->toDateString(), 'weight' => 84, 'body_fat' => 20, 'waist' => 92]);
        Measurement::query()->create(['member_id' => $player->id, 'date' => $today->toDateString(), 'weight' => 82.5, 'body_fat' => 18.7, 'waist' => 90]);

        $session = app(WorkoutService::class)->start($player, $program->id, $firstDay->id, $today->subDay()->toDateString());
        $bench = collect($session->exercises)->first();
        foreach ([[10, 60, 7], [8, 65, 8], [6, 70, 9]] as $n => [$reps, $weight, $rpe]) {
            Performance::query()->create([
                'workout_session_id' => $session->id, 'training_day_exercise_id' => $bench['id'], 'exercise_id' => $bench['exercise']['id'],
                'set_number' => $n + 1, 'actual_reps' => $reps, 'actual_weight' => $weight, 'rpe' => $rpe,
            ]);
        }
    }
}
