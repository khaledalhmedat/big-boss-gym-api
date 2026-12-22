<?php

namespace Tests\Feature\Gym;

use App\Modules\Core\Models\DeviceToken;
use App\Modules\Core\Models\Notification;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\NotificationService;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\NutritionPlan;
use App\Modules\Gym\Models\Plan;
use App\Modules\Gym\Models\Subscription;
use App\Modules\Gym\Models\TrainingProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** F12 — notifications: reading them, who gets what, broadcasts, reminders and FCM push. */
class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $coach;

    private User $playerUser;

    private Member $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->coach = User::factory()->coach()->create(['name' => 'Coach Ali']);
        $this->playerUser = User::factory()->player()->create(['name' => 'Omar']);
        $this->player = Member::factory()->create(['user_id' => $this->playerUser->id, 'name' => 'Omar', 'coach_id' => $this->coach->id]);
    }

    private function notificationsOf(User $user): array
    {
        return Notification::query()->where('user_id', $user->id)->orderBy('id')->get()->all();
    }

    // ---- Reading ------------------------------------------------------------

    #[Test]
    public function a_user_reads_and_marks_their_notifications(): void
    {
        $service = app(NotificationService::class);
        $service->send($this->playerUser, 'broadcast', 'First', 'Hello');
        $service->send($this->playerUser, 'broadcast', 'Second', 'Hi', ['x' => 1]);
        $service->send($this->coach, 'broadcast', 'Not yours', '...');

        $as = $this->actingWithToken($this->playerUser);

        $as->getJson(self::API.'/notifications')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.title', 'Second')
            ->assertJsonPath('data.0.data', ['x' => 1])
            ->assertJsonPath('data.1.data', [])
            ->assertJsonPath('data.0.read_at', null)
            ->assertJsonStructure(['data' => [['id', 'type', 'title', 'body', 'data', 'read_at', 'created_at']]]);

        $as->getJson(self::API.'/notifications/unread-count')->assertExactJson(['data' => ['count' => 2]]);

        $first = $this->notificationsOf($this->playerUser)[0];
        $as->patchJson(self::API."/notifications/{$first->id}/read")->assertOk()
            ->assertJsonPath('data.id', $first->id)
            ->assertJsonPath('data.data', []);
        $this->assertNotNull($first->refresh()->read_at);

        $as->getJson(self::API.'/notifications?unread=true')->assertJsonPath('meta.total', 1);

        $as->postJson(self::API.'/notifications/read-all')->assertNoContent();
        $as->getJson(self::API.'/notifications/unread-count')->assertExactJson(['data' => ['count' => 0]]);

        // Someone else's notification does not exist for this user.
        $theirs = $this->notificationsOf($this->coach)[0];
        $this->assertApiError($as->patchJson(self::API."/notifications/{$theirs->id}/read"), 404, 'not_found');
    }

    // ---- Who gets what --------------------------------------------------------

    #[Test]
    public function the_player_is_told_about_appointments_except_completed_ones(): void
    {
        $id = $this->actingWithToken($this->coach)->postJson(self::API.'/appointments', [
            'player_id' => $this->player->id, 'trainer_id' => $this->coach->id,
            'date' => '2026-12-30', 'time' => '17:30', 'type' => 'assessment',
        ])->json('data.id');

        $created = $this->notificationsOf($this->playerUser)[0];
        $this->assertSame('appointment', $created->type);
        $this->assertSame(['appointment_id' => $id], $created->data);
        $this->assertSame('موعد جديد', $created->title);
        $this->assertStringContainsString('تقييم', $created->body);
        $this->assertStringContainsString('Coach Ali', $created->body);

        $this->actingWithToken($this->coach)->patchJson(self::API."/appointments/{$id}/status", ['status' => 'completed']);
        $this->assertCount(1, $this->notificationsOf($this->playerUser));
    }

    #[Test]
    public function assigning_programs_and_plans_notifies_the_player(): void
    {
        $program = TrainingProgram::query()->create(['name' => 'Strength', 'level' => 'beginner']);
        $plan = NutritionPlan::query()->create(['name' => 'Cutting']);

        $this->actingWithToken($this->coach)->postJson(self::API."/players/{$this->player->id}/training-programs", ['training_program_id' => $program->id, 'start_date' => '2026-12-23']);
        $this->actingWithToken($this->coach)->postJson(self::API."/players/{$this->player->id}/nutrition-plans", ['nutrition_plan_id' => $plan->id, 'start_date' => '2026-12-23']);

        [$training, $nutrition] = $this->notificationsOf($this->playerUser);
        $this->assertSame('training_assigned', $training->type);
        $this->assertSame($program->id, $training->data['program_id']);
        $this->assertArrayHasKey('assignment_id', $training->data);
        $this->assertSame('nutrition_assigned', $nutrition->type);
        $this->assertSame($plan->id, $nutrition->data['plan_id']);
    }

    #[Test]
    public function requests_notify_all_staff_and_rejections_notify_the_player(): void
    {
        $otherCoach = User::factory()->coach()->create();
        User::factory()->coach()->disabled()->create();

        $id = $this->actingWithToken($this->playerUser)->postJson(self::API.'/program-requests', ['type' => 'training'])->json('data.id');

        foreach ([$this->admin, $this->coach, $otherCoach] as $staff) {
            $notification = $this->notificationsOf($staff)[0];
            $this->assertSame('program_request_created', $notification->type);
            $this->assertSame(['request_id' => $id, 'type' => 'training'], $notification->data);
        }
        $this->assertSame(3, Notification::query()->where('type', 'program_request_created')->count());

        $this->actingWithToken($this->coach)->postJson(self::API."/program-requests/{$id}/reject", ['reason' => 'Renew first']);

        $rejected = $this->notificationsOf($this->playerUser)[0];
        $this->assertSame('program_request_rejected', $rejected->type);
        $this->assertSame(['request_id' => $id], $rejected->data);
        $this->assertStringContainsString('Renew first', $rejected->body);
    }

    #[Test]
    public function players_without_an_active_account_get_nothing(): void
    {
        $invited = Member::factory()->create(['user_id' => User::factory()->player()->invited()->create()->id]);
        $program = TrainingProgram::query()->create(['name' => 'Strength', 'level' => 'beginner']);

        $this->actingWithToken($this->coach)->postJson(self::API."/players/{$invited->id}/training-programs", ['training_program_id' => $program->id, 'start_date' => '2026-12-23'])
            ->assertCreated();

        $this->assertSame(0, Notification::query()->count());
    }

    // ---- Broadcast ------------------------------------------------------------

    #[Test]
    public function admin_broadcasts_to_an_audience(): void
    {
        $otherCoach = User::factory()->coach()->create();
        $noCoachUser = User::factory()->player()->create();
        Member::factory()->create(['user_id' => $noCoachUser->id]);
        $otherCoachsUser = User::factory()->player()->create();
        Member::factory()->create(['user_id' => $otherCoachsUser->id, 'coach_id' => $otherCoach->id]);
        User::factory()->player()->disabled()->create();

        $send = fn (array $body) => $this->actingWithToken($this->admin)->postJson(self::API.'/notifications/broadcast', $body + ['title' => 'Closed Friday', 'body' => 'The gym is closed on Friday.']);

        $send(['audience' => 'all_players'])->assertCreated()->assertExactJson(['data' => ['recipients' => 3]]);
        $send(['audience' => 'coach_players'])->assertExactJson(['data' => ['recipients' => 2]]);
        $send(['audience' => 'coach_players', 'coach_id' => $this->coach->id])->assertExactJson(['data' => ['recipients' => 1]]);
        $send(['audience' => 'user_ids', 'user_ids' => [$this->coach->id, $noCoachUser->id]])->assertExactJson(['data' => ['recipients' => 2]]);

        $notification = $this->notificationsOf($this->playerUser)[0];
        $this->assertSame('broadcast', $notification->type);
        $this->assertSame('Closed Friday', $notification->title);

        $this->assertApiError($send(['audience' => 'everyone']), 422, 'validation_failed')->assertJsonValidationErrors(['audience']);
        $this->assertApiError($send(['audience' => 'user_ids']), 422, 'validation_failed')->assertJsonValidationErrors(['user_ids']);
        $this->assertApiError(
            $this->actingWithToken($this->coach)->postJson(self::API.'/notifications/broadcast', ['title' => 'x', 'body' => 'y', 'audience' => 'all_players']),
            403,
            'forbidden',
        );
    }

    // ---- Subscription reminders -----------------------------------------------

    #[Test]
    public function reminders_go_out_7_and_3_days_before_on_the_last_day_and_the_day_after_once_each(): void
    {
        $this->travelTo('2026-12-01 07:00:00'); // 10:00 in Damascus
        $plan = Plan::query()->create(['name' => 'Monthly', 'months' => 1, 'price' => '100.00']);
        $subscription = Subscription::query()->create([
            'member_id' => $this->player->id, 'plan_id' => $plan->id, 'start_date' => '2026-11-10',
            'end_date' => '2026-12-10', 'price' => '100.00', 'paid' => '100.00', 'status' => 'active',
        ]);

        // Ends 2026-12-10: reminders on the 3rd (7 days), 7th (3 days), 10th (last day) and 11th (ended).
        $expected = ['2026-12-02' => null, '2026-12-03' => 7, '2026-12-05' => null, '2026-12-07' => 3, '2026-12-10' => 0, '2026-12-11' => -1, '2026-12-12' => null];

        foreach ($expected as $day => $daysLeft) {
            $this->travelTo("{$day} 07:00:00");
            $lastId = (int) Notification::query()->max('id');

            $this->artisan('subscriptions:remind')->assertSuccessful();
            $this->artisan('subscriptions:remind')->assertSuccessful(); // a second run sends nothing more

            $new = Notification::query()->where('id', '>', $lastId)->get();
            $this->assertCount($daysLeft === null ? 0 : 1, $new, "on {$day}");

            if ($daysLeft !== null) {
                $this->assertSame('subscription_expiring', $new->first()->type);
                $this->assertSame(['subscription_id' => $subscription->id, 'days_left' => $daysLeft], $new->first()->data);
            }
        }
    }

    #[Test]
    public function a_player_who_renewed_is_not_reminded(): void
    {
        $this->travelTo('2026-12-03 07:00:00');
        $plan = Plan::query()->create(['name' => 'Monthly', 'months' => 1, 'price' => '100.00']);
        foreach ([['2026-11-10', '2026-12-10'], ['2026-12-11', '2027-01-11']] as [$start, $end]) {
            Subscription::query()->create([
                'member_id' => $this->player->id, 'plan_id' => $plan->id, 'start_date' => $start,
                'end_date' => $end, 'price' => '100.00', 'paid' => '100.00', 'status' => 'active',
            ]);
        }

        $this->artisan('subscriptions:remind')->expectsOutput('Sent 0 reminder(s).');
    }

    // ---- FCM push ----------------------------------------------------------------

    #[Test]
    public function a_notification_is_pushed_to_each_device_and_dead_tokens_are_removed(): void
    {
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        // On Windows (XAMPP) OpenSSL needs its config file to make keys.
        foreach (['C:/xampp/php/extras/openssl/openssl.cnf', 'C:/xampp/apache/conf/openssl.cnf'] as $config) {
            if (PHP_OS_FAMILY === 'Windows' && is_file($config)) {
                $options['config'] = $config;
                break;
            }
        }
        $key = openssl_pkey_new($options);
        if ($key === false) {
            $this->markTestSkipped('OpenSSL cannot generate a test key on this machine.');
        }
        openssl_pkey_export($key, $privateKey, null, $options);

        $path = storage_path('framework/testing/firebase-test-key.json');
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, json_encode([
            'type' => 'service_account', 'project_id' => 'test-project', 'private_key' => $privateKey,
            'client_email' => 'push@test-project.iam.gserviceaccount.com', 'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));
        config(['services.fcm.credentials' => $path]);

        DeviceToken::query()->create(['user_id' => $this->playerUser->id, 'token' => 'good-token', 'platform' => 'android']);
        DeviceToken::query()->create(['user_id' => $this->playerUser->id, 'token' => 'dead-token', 'platform' => 'ios']);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'test-access-token', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => fn ($request) => $request['message']['token'] === 'dead-token'
                ? Http::response(['error' => ['code' => 404, 'message' => 'Requested entity was not found.', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                : Http::response(['name' => 'projects/test-project/messages/1']),
        ]);

        app(NotificationService::class)->send($this->playerUser, 'broadcast', 'Hello', 'World', ['x' => 5]);

        Http::assertSent(fn ($request) => $request->url() === 'https://fcm.googleapis.com/v1/projects/test-project/messages:send'
            && $request->hasHeader('Authorization', 'Bearer test-access-token')
            && $request['message']['token'] === 'good-token'
            && $request['message']['notification'] === ['title' => 'Hello', 'body' => 'World']
            && $request['message']['data']['type'] === 'broadcast'
            && $request['message']['data']['x'] === '5');

        $this->assertSame(['good-token'], DeviceToken::query()->pluck('token')->all());

        @unlink($path);
    }

    #[Test]
    public function without_a_firebase_key_notifications_are_still_saved(): void
    {
        Http::fake();
        DeviceToken::query()->create(['user_id' => $this->playerUser->id, 'token' => 'some-token', 'platform' => 'android']);

        app(NotificationService::class)->send($this->playerUser, 'broadcast', 'Hello', 'World');

        $this->assertSame(1, Notification::query()->count());
        Http::assertNothingSent();
    }
}
