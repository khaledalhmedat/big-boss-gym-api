<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\Appointment;
use App\Modules\Gym\Models\Attendance;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\Payment;
use App\Modules\Gym\Models\Plan;
use App\Modules\Gym\Models\Subscription;
use App\Modules\Gym\Models\Task;
use App\Support\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** F17 — gym dashboard and reports (admin only, ?format=csv). */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Plan $plan;

    private Member $omar;

    private Member $lina;

    private Member $sami;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00'); // noon in Damascus

        $this->admin = User::factory()->admin()->create(['name' => 'Boss']);
        $this->plan = Plan::query()->create(['name' => 'Monthly', 'months' => 1, 'price' => '100000.00']);
        $coach = User::factory()->coach()->create();

        // Omar: active, fully paid, ends in 5 days → a renewal.
        $this->omar = Member::factory()->create(['name' => 'Omar', 'coach_id' => $coach->id]);
        $this->subscription($this->omar, '2026-11-25', '2026-12-25', '100000.00', 'active');
        // Lina: pending, half paid, ends next month.
        $this->lina = Member::factory()->create(['name' => 'Lina']);
        $this->subscription($this->lina, '2026-12-10', '2027-01-10', '40000.00', 'pending_payment');
        // Sami: expired, owes 30000 on an old subscription; never renewed.
        $this->sami = Member::factory()->create(['name' => 'Sami']);
        $this->subscription($this->sami, '2026-10-01', '2026-11-01', '70000.00', 'expired');
        // Nour: never subscribed.
        Member::factory()->create(['name' => 'Nour']);
    }

    private function subscription(Member $member, string $start, string $end, string $paid, string $status): Subscription
    {
        $sub = Subscription::query()->create([
            'member_id' => $member->id, 'plan_id' => $this->plan->id, 'start_date' => $start, 'end_date' => $end,
            'price' => '100000.00', 'paid' => $paid, 'status' => $status,
        ]);
        if (bccomp($paid, '0', 2) > 0) {
            Payment::query()->create([
                'subscription_id' => $sub->id, 'member_id' => $member->id, 'service' => 'Monthly', 'total' => '100000.00',
                'amount' => $paid, 'remaining' => bcsub('100000.00', $paid, 2), 'method' => 'cash', 'paid_on' => $start,
            ]);
        }

        return $sub;
    }

    private function report(string $uri, ?User $user = null): TestResponse
    {
        return $this->actingWithToken($user ?? $this->admin)->getJson(self::API.'/'.$uri);
    }

    #[Test]
    public function the_dashboard_sums_up_the_gym(): void
    {
        Attendance::query()->create(['member_id' => $this->omar->id, 'date' => '2026-12-20', 'time' => '10:00']);
        Payment::query()->create([
            'subscription_id' => $this->lina->subscriptions()->first()->id, 'member_id' => $this->lina->id, 'service' => 'Monthly',
            'total' => '100000.00', 'amount' => '10000.00', 'remaining' => '50000.00', 'method' => 'cash', 'paid_on' => '2026-12-20',
        ]);
        Task::query()->create(['title' => 'Call Sami', 'assignee_id' => $this->admin->id, 'due_date' => '2026-12-19', 'priority' => 'high', 'status' => 'new']);
        Task::query()->create(['title' => 'Done already', 'assignee_id' => $this->admin->id, 'due_date' => '2026-12-19', 'status' => 'done']);
        Appointment::query()->create(['member_id' => $this->omar->id, 'trainer_id' => $this->admin->id, 'date' => '2026-12-22', 'time' => '18:00', 'type' => 'assessment']);
        app(AuditLogger::class)->log('payment.recorded', $this->omar, actor: $this->admin, ref: 'PAY-000009');

        $data = $this->report('dashboard')->assertOk()->json('data');

        $this->assertSame([
            'players_total' => 4,
            'active_subscriptions' => 1,
            'pending_subscriptions' => 1,
            'expiring_soon' => 1,
            'revenue_month' => ['SYP' => '50000.00', 'USD' => '0.00'],  // Lina 40000 + 10000 today; Omar paid in November
            'payments_today' => ['SYP' => '10000.00', 'USD' => '0.00'],
            'outstanding' => ['SYP' => '90000.00', 'USD' => '0.00'],    // Lina 60000 + Sami 30000
            'attendance_today' => 1,
        ], $data['stats']);

        $this->assertSame([[
            'subscription_id' => $this->omar->subscriptions()->first()->id,
            'player' => ['id' => $this->omar->id, 'name' => 'Omar'],
            'plan_name' => 'Monthly', 'end_date' => '2026-12-25', 'days_left' => 5, 'remaining' => '0.00',
        ]], $data['renewals']);
        $this->assertSame(['Call Sami'], array_column($data['tasks_due'], 'title'));
        $this->assertSame('2026-12-22', $data['appointments_upcoming'][0]['date']);
        $this->assertSame(['icon' => 'cash', 'text' => 'Payment PAY-000009 recorded', 'user' => ['id' => $this->admin->id, 'name' => 'Boss']],
            array_diff_key($data['recent_activity'][0], ['at' => 1]));

        // The text follows Accept-Language.
        $this->withHeader('Accept-Language', 'ar')->report('dashboard')->assertJsonPath('data.recent_activity.0.text', 'سُجّلت دفعة PAY-000009');
    }

    #[Test]
    public function a_renewed_player_is_not_listed_for_renewal(): void
    {
        $this->subscription($this->omar, '2026-12-26', '2027-01-26', '0.00', 'pending_payment');

        $this->report('dashboard')->assertJsonPath('data.stats.expiring_soon', 0)->assertJsonCount(0, 'data.renewals');
    }

    #[Test]
    public function the_subscriptions_report_filters_by_start_date_and_status(): void
    {
        $all = $this->report('reports/subscriptions?from=2026-10-01&to=2026-12-31')->assertOk()->json('data');
        $this->assertSame(['count' => 3, 'total' => '300000.00', 'paid' => '210000.00', 'remaining' => '90000.00'], $all['summary']);
        $this->assertSame(['player', 'plan_name', 'status', 'start_date', 'end_date', 'price', 'paid', 'remaining'], array_keys($all['rows'][0]));

        // Default range = this month.
        $this->report('reports/subscriptions')->assertJsonPath('data.summary.count', 1)->assertJsonPath('data.rows.0.player.name', 'Lina');
        $this->report('reports/subscriptions?from=2026-10-01&to=2026-12-31&status=expired')
            ->assertJsonPath('data.summary.count', 1)->assertJsonPath('data.rows.0.remaining', '30000.00');
    }

    #[Test]
    public function the_attendance_report_counts_visits(): void
    {
        foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $day) {
            Attendance::query()->create(['member_id' => $this->omar->id, 'date' => $day, 'time' => '10:00']);
        }
        Attendance::query()->create(['member_id' => $this->lina->id, 'date' => '2026-12-02', 'time' => '11:00']);

        $report = $this->report('reports/attendance?from=2026-12-01&to=2026-12-04')->assertOk()->json('data');
        $this->assertSame(['total_visits' => 4, 'unique_players' => 2, 'avg_per_day' => 1], $report['summary']);
        $this->assertSame(['player' => ['id' => $this->omar->id, 'name' => 'Omar'], 'visits' => 3, 'last_visit' => '2026-12-03'], $report['rows'][0]);

        $this->report("reports/attendance?from=2026-12-01&to=2026-12-04&player_id={$this->lina->id}")
            ->assertJsonPath('data.summary.total_visits', 1)->assertJsonCount(1, 'data.rows');
    }

    #[Test]
    public function the_players_report_shows_the_current_status_and_what_is_owed(): void
    {
        $report = $this->report('reports/players')->assertOk()->json('data');

        $this->assertSame(['total' => 4, 'active' => 1, 'expired' => 1, 'pending' => 1], $report['summary']);
        $rows = collect($report['rows'])->keyBy('player.name');
        $this->assertSame(['plan_name' => 'Monthly', 'status' => 'expired', 'end_date' => '2026-11-01', 'balance_due' => '30000.00'],
            array_diff_key($rows['Sami'], ['player' => 1]));
        $this->assertSame(['plan_name' => null, 'status' => 'none', 'end_date' => null, 'balance_due' => '0.00'], array_diff_key($rows['Nour'], ['player' => 1]));

        $this->report('reports/players?status=none')->assertJsonPath('data.summary.total', 1)->assertJsonPath('data.rows.0.player.name', 'Nour');
        $this->report('reports/players?status=pending_payment')->assertJsonPath('data.rows.0.player.name', 'Lina');
        $this->report("reports/players?coach_id={$this->omar->coach_id}")->assertJsonPath('data.summary.total', 1);
        $this->report("reports/players?plan_id={$this->plan->id}")->assertJsonPath('data.summary.total', 3);
    }

    #[Test]
    public function reports_export_csv_with_a_bom(): void
    {
        $response = $this->report('reports/subscriptions?from=2026-10-01&to=2026-12-31&format=csv')->assertOk();

        $this->assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        $csv = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));
        $this->assertSame(['player', 'plan_name', 'status', 'start_date', 'end_date', 'price', 'paid', 'remaining'], $lines[0]);
        $this->assertCount(4, $lines);
        $this->assertContains('Sami', array_column($lines, 0)); // nested { id, name } → name

        $this->assertApiError($this->report('reports/players?format=pdf'), 422, 'validation_failed');
    }

    #[Test]
    public function only_the_admin_sees_the_dashboard_and_reports(): void
    {
        foreach ([User::factory()->coach()->create(), User::factory()->player()->create(), User::factory()->customer()->create()] as $user) {
            foreach (['dashboard', 'reports/subscriptions', 'reports/attendance', 'reports/players'] as $uri) {
                $this->assertApiError($this->report($uri, $user), 403, 'forbidden');
            }
        }
    }
}
