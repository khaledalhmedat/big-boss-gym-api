<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\Payment;
use App\Modules\Gym\Models\Plan;
use App\Modules\Gym\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $coach;

    private Member $player;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        // Noon in Damascus, so "today" is the same date in UTC and gym time.
        $this->travelTo('2026-12-20 09:00:00');

        $this->admin = User::factory()->admin()->create();
        $this->coach = User::factory()->coach()->create();
        $this->player = Member::factory()->create(['name' => 'Omar']);
        $this->plan = Plan::query()->create(['name' => '3 months', 'months' => 3, 'price' => '300000.00']);
    }

    private function subscribe(array $body = []): TestResponse
    {
        return $this->actingWithToken($this->admin)->postJson(self::API.'/subscriptions', $body + [
            'player_id' => $this->player->id,
            'plan_id' => $this->plan->id,
            'start_date' => '2026-12-20',
            'paid_amount' => '300000',
            'method' => 'cash',
        ]);
    }

    // ---- Permissions ---------------------------------------------------------

    #[Test]
    public function money_endpoints_are_admin_only(): void
    {
        $sub = $this->subscribe()->json('data');

        foreach ([$this->coach, User::factory()->player()->create()] as $user) {
            $as = $this->actingWithToken($user);
            $this->assertApiError($as->getJson(self::API.'/plans'), 403, 'forbidden');
            $this->assertApiError($as->getJson(self::API.'/subscriptions'), 403, 'forbidden');
            $this->assertApiError($as->getJson(self::API.'/payments'), 403, 'forbidden');
            $this->assertApiError($as->getJson(self::API."/players/{$this->player->id}/payments"), 403, 'forbidden');
            $this->assertApiError(
                $as->withHeader('Idempotency-Key', 'k1')->postJson(self::API."/subscriptions/{$sub['id']}/payments", ['amount' => '1', 'method' => 'cash']),
                403,
                'forbidden',
            );
        }
    }

    #[Test]
    public function coaches_see_subscriptions_without_amounts(): void
    {
        $this->subscribe(['paid_amount' => '100000']);

        $coachView = $this->actingWithToken($this->coach)->getJson(self::API."/players/{$this->player->id}/subscriptions")
            ->assertOk()
            ->json('data.0');

        $this->assertSame('pending_payment', $coachView['status']);
        $this->assertArrayNotHasKey('price', $coachView);
        $this->assertArrayNotHasKey('paid', $coachView);
        $this->assertArrayNotHasKey('remaining', $coachView);

        $this->actingWithToken($this->admin)->getJson(self::API."/players/{$this->player->id}/subscriptions")
            ->assertJsonPath('data.0.price', '300000.00')
            ->assertJsonPath('data.0.paid', '100000.00')
            ->assertJsonPath('data.0.remaining', '200000.00')
            ->assertJsonPath('data.0.currency', 'SYP');
    }

    #[Test]
    public function a_player_reads_only_their_own_subscription_status(): void
    {
        $user = User::factory()->player()->create();
        $this->player->update(['user_id' => $user->id]);
        $other = Member::factory()->create();
        $this->subscribe();

        $this->actingWithToken($user)->getJson(self::API."/players/{$this->player->id}/subscription-status")
            ->assertOk()
            ->assertExactJson(['data' => ['status' => 'active', 'end_date' => '2027-03-20', 'days_left' => 90]]);

        $this->assertApiError(
            $this->actingWithToken($user)->getJson(self::API."/players/{$other->id}/subscription-status"),
            403,
            'forbidden',
        );

        // No subscription yet: nulls.
        $this->actingWithToken($this->coach)->getJson(self::API."/players/{$other->id}/subscription-status")
            ->assertExactJson(['data' => ['status' => null, 'end_date' => null, 'days_left' => null]]);
    }

    // ---- Plans ---------------------------------------------------------------

    #[Test]
    public function admin_manages_plans_and_the_list_has_no_pagination(): void
    {
        $id = $this->actingWithToken($this->admin)->postJson(self::API.'/plans', ['name' => 'Monthly', 'months' => 1, 'price' => 125000])
            ->assertCreated()
            ->assertJsonPath('data.price', '125000.00')
            ->assertJsonPath('data.active', true)
            ->json('data.id');

        $this->actingWithToken($this->admin)->putJson(self::API."/plans/{$id}", ['name' => 'Monthly', 'months' => 1, 'price' => '130000.50', 'active' => false])
            ->assertOk()
            ->assertJsonPath('data.price', '130000.50')
            ->assertJsonPath('data.active', false);

        $this->actingWithToken($this->admin)->getJson(self::API.'/plans')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('meta');

        $this->assertApiError(
            $this->actingWithToken($this->admin)->postJson(self::API.'/plans', ['name' => 'X', 'months' => 0, 'price' => '-5']),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['name', 'months', 'price']);
    }

    // ---- Create & renew ------------------------------------------------------

    #[Test]
    public function a_fully_paid_subscription_is_active_and_ends_after_the_plan_months(): void
    {
        $this->subscribe()->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.start_date', '2026-12-20')
            ->assertJsonPath('data.end_date', '2027-03-20')
            ->assertJsonPath('data.plan', ['id' => $this->plan->id, 'name' => '3 months', 'months' => 3])
            ->assertJsonPath('data.player', ['id' => $this->player->id, 'name' => 'Omar'])
            ->assertJsonPath('data.remaining', '0.00');

        $payment = Payment::query()->sole();
        $this->assertSame('300000.00', $payment->amount);
        $this->assertSame(sprintf('PAY-%06d', $payment->id), $payment->no);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.recorded', 'ref' => $payment->no]);
    }

    #[Test]
    public function a_partly_paid_or_unpaid_subscription_is_pending_payment(): void
    {
        $this->subscribe(['paid_amount' => '100000.50'])
            ->assertJsonPath('data.status', 'pending_payment')
            ->assertJsonPath('data.paid', '100000.50')
            ->assertJsonPath('data.remaining', '199999.50');

        $this->subscribe(['paid_amount' => '0'])->assertJsonPath('data.status', 'pending_payment');

        $this->assertSame(1, Payment::query()->count()); // nothing paid → no payment row
    }

    #[Test]
    public function create_rejects_over_payment_an_inactive_plan_and_bad_input(): void
    {
        $this->assertApiError($this->subscribe(['paid_amount' => '300000.01']), 422, 'over_payment')
            ->assertJsonValidationErrors(['paid_amount']);

        $this->plan->update(['active' => false]);
        $this->assertApiError($this->subscribe(), 422, 'validation_failed')->assertJsonValidationErrors(['plan_id']);

        $this->assertApiError(
            $this->subscribe(['paid_amount' => '1.234', 'method' => 'bitcoin', 'start_date' => '20/12/2026']),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['paid_amount', 'method', 'start_date']);

        $this->assertSame(0, Subscription::query()->count());
    }

    #[Test]
    public function renewal_starts_the_day_after_the_running_subscription_ends(): void
    {
        $this->subscribe(); // 2026-12-20 → 2027-03-20

        $this->actingWithToken($this->admin)->postJson(self::API.'/subscriptions/renew', [
            'player_id' => $this->player->id,
            'plan_id' => $this->plan->id,
            'paid_amount' => '50000',
            'method' => 'card',
        ])->assertCreated()
            ->assertJsonPath('data.subscription.start_date', '2027-03-21')
            ->assertJsonPath('data.subscription.end_date', '2027-06-21')
            ->assertJsonPath('data.subscription.status', 'pending_payment')
            ->assertJsonPath('data.payment.paid', '50000.00')
            ->assertJsonPath('data.payment.method', 'card');

        $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.renewed']);
    }

    #[Test]
    public function renewal_without_a_running_subscription_starts_today(): void
    {
        $this->actingWithToken($this->admin)->postJson(self::API.'/subscriptions/renew', [
            'player_id' => $this->player->id,
            'plan_id' => $this->plan->id,
            'paid_amount' => '0',
            'method' => 'cash',
        ])->assertCreated()
            ->assertJsonPath('data.subscription.start_date', '2026-12-20')
            ->assertJsonPath('data.payment', null);
    }

    // ---- Payments ------------------------------------------------------------

    #[Test]
    public function paying_the_rest_activates_the_subscription(): void
    {
        $id = $this->subscribe(['paid_amount' => '100000'])->json('data.id');

        $this->actingWithToken($this->admin)->withHeader('Idempotency-Key', 'pay-1')
            ->postJson(self::API."/subscriptions/{$id}/payments", ['amount' => '200000', 'method' => 'transfer'])
            ->assertCreated()
            ->assertJsonPath('data.payment.total', '300000.00')
            ->assertJsonPath('data.payment.paid', '200000.00')
            ->assertJsonPath('data.payment.remaining', '0.00')
            ->assertJsonPath('data.payment.service', '3 months')
            ->assertJsonPath('data.payment.processed_by.id', $this->admin->id)
            ->assertJsonPath('data.subscription.status', 'active');
    }

    #[Test]
    public function a_payment_above_what_remains_is_rejected(): void
    {
        $id = $this->subscribe(['paid_amount' => '100000'])->json('data.id');

        $this->assertApiError(
            $this->actingWithToken($this->admin)->withHeader('Idempotency-Key', 'pay-2')
                ->postJson(self::API."/subscriptions/{$id}/payments", ['amount' => '200000.01', 'method' => 'cash']),
            422,
            'over_payment',
        )->assertJsonValidationErrors(['amount']);

        $this->assertApiError(
            $this->actingWithToken($this->admin)->withHeader('Idempotency-Key', 'pay-3')
                ->postJson(self::API."/subscriptions/{$id}/payments", ['amount' => '0', 'method' => 'cash']),
            422,
            'validation_failed',
        );
    }

    #[Test]
    public function the_same_idempotency_key_never_pays_twice(): void
    {
        $id = $this->subscribe(['paid_amount' => '0'])->json('data.id');
        $send = fn () => $this->actingWithToken($this->admin)->withHeader('Idempotency-Key', 'same-key')
            ->postJson(self::API."/subscriptions/{$id}/payments", ['amount' => '1000', 'method' => 'cash']);

        $first = $send()->assertCreated();
        $second = $send()->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.payment.no'), $second->json('data.payment.no'));
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame('1000.00', Subscription::query()->find($id)->paid);

        // The payment endpoint requires the header.
        $this->assertApiError(
            $this->flushHeaders()->actingWithToken($this->admin)->postJson(self::API."/subscriptions/{$id}/payments", ['amount' => '1', 'method' => 'cash']),
            422,
            'idempotency_key_required',
        );
    }

    #[Test]
    public function payments_list_is_filtered(): void
    {
        $this->subscribe(['paid_amount' => '1000', 'method' => 'cash']);
        $this->subscribe(['paid_amount' => '2000', 'method' => 'card']);

        $this->actingWithToken($this->admin)->getJson(self::API.'/payments?method=card')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.paid', '2000.00')
            ->assertJsonPath('meta.total', 1);

        $this->actingWithToken($this->admin)->getJson(self::API.'/payments?from=2026-12-21')->assertJsonCount(0, 'data');
        $firstNo = Payment::query()->orderBy('id')->value('no');
        $this->actingWithToken($this->admin)->getJson(self::API.'/payments?q='.$firstNo)->assertJsonCount(1, 'data');
        $this->actingWithToken($this->admin)->getJson(self::API."/players/{$this->player->id}/payments")->assertJsonCount(2, 'data');
    }

    // ---- Status & expiry -----------------------------------------------------

    #[Test]
    public function admin_can_stop_a_subscription_but_not_revive_an_ended_one(): void
    {
        $id = $this->subscribe()->json('data.id');

        $this->actingWithToken($this->admin)->patchJson(self::API."/subscriptions/{$id}/status", ['status' => 'expired'])
            ->assertOk()->assertJsonPath('data.status', 'expired');

        $this->actingWithToken($this->admin)->patchJson(self::API."/subscriptions/{$id}/status", ['status' => 'active'])
            ->assertOk()->assertJsonPath('data.status', 'active');

        $this->travelTo('2027-04-01 09:00:00');
        $this->assertApiError(
            $this->actingWithToken($this->admin)->patchJson(self::API."/subscriptions/{$id}/status", ['status' => 'active']),
            409,
            'conflict',
        );
    }

    #[Test]
    public function the_daily_command_expires_ended_subscriptions(): void
    {
        $id = $this->subscribe()->json('data.id'); // ends 2027-03-20

        $this->travelTo('2027-03-20 09:00:00');
        $this->artisan('subscriptions:expire')->assertSuccessful();
        $this->assertSame('active', Subscription::query()->find($id)->status->value); // last day still valid

        $this->travelTo('2027-03-21 09:00:00');
        $this->artisan('subscriptions:expire')->expectsOutput('Expired 1 subscription(s).');
        $this->assertSame('expired', Subscription::query()->find($id)->status->value);
    }

    #[Test]
    public function the_players_list_and_details_show_the_subscription_and_counts(): void
    {
        $this->subscribe();

        $this->actingWithToken($this->coach)->getJson(self::API.'/players')
            ->assertJsonPath('data.0.subscription', ['status' => 'active', 'end_date' => '2027-03-20']);

        $this->actingWithToken($this->admin)->getJson(self::API."/players/{$this->player->id}")
            ->assertJsonPath('data.counts', [
                'subscriptions' => 1, 'attendance' => 0, 'appointments' => 0, 'tasks' => 0,
                'measurements' => 0, 'photos' => 0, 'workout_sessions' => 0, 'payments' => 1,
            ]);

        // Coaches do not get the payments count.
        $this->actingWithToken($this->coach)->getJson(self::API."/players/{$this->player->id}")
            ->assertJsonMissingPath('data.counts.payments');
    }

    #[Test]
    public function subscriptions_list_is_filtered(): void
    {
        $this->subscribe();
        $this->subscribe(['paid_amount' => '0', 'player_id' => Member::factory()->create(['name' => 'Rami'])->id]);

        $this->actingWithToken($this->admin)->getJson(self::API.'/subscriptions?status=pending_payment')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.player.name', 'Rami');

        $this->actingWithToken($this->admin)->getJson(self::API.'/subscriptions?q=omar')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1);
    }
}
