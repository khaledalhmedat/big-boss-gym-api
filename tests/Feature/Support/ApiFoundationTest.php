<?php

namespace Tests\Feature\Support;

use App\Modules\Core\Http\Resources\UserResource;
use App\Modules\Core\Models\User;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use App\Support\Idempotency\IdempotencyKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Cross-cutting API rules from the contract: error body, roles, idempotency, pagination, locale. */
class ApiFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::prefix('api/v1/_test')->middleware('api')->group(function () {
            Route::middleware(['auth:sanctum', 'active', 'role:admin,coach'])
                ->get('staff-only', fn () => ['ok' => true]);

            Route::middleware(['auth:sanctum', 'idempotent'])->post('pay', function () {
                $counter = cache()->increment('pay-counter');

                return response()->json(['data' => ['executions' => $counter, 'amount' => request('amount')]], 201);
            });

            Route::get('users', fn () => UserResource::collection(User::query()->orderBy('id')->paginate(request('per_page', 2))));

            Route::get('conflict', fn () => throw ApiException::of(ErrorCode::AlreadyCheckedIn));
        });
    }

    #[Test]
    public function unknown_routes_return_404_in_the_unified_format(): void
    {
        $this->assertApiError($this->getJson(self::API.'/does-not-exist'), 404, 'not_found');
    }

    #[Test]
    public function json_is_returned_even_without_an_accept_header(): void
    {
        $this->get(self::API.'/me')->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
    }

    #[Test]
    public function wrong_http_method_returns_405(): void
    {
        $this->assertApiError($this->getJson(self::API.'/auth/login'), 405, 'method_not_allowed');
    }

    #[Test]
    public function business_errors_carry_their_own_status_and_code(): void
    {
        $this->assertApiError($this->getJson(self::API.'/_test/conflict'), 409, 'already_checked_in');
    }

    #[Test]
    public function error_messages_follow_accept_language(): void
    {
        $this->getJson(self::API.'/me', ['Accept-Language' => 'ar'])
            ->assertJsonPath('message', 'يجب تسجيل الدخول.');

        $this->getJson(self::API.'/me', ['Accept-Language' => 'en'])
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    #[Test]
    public function role_middleware_returns_403_for_other_roles(): void
    {
        $this->actingWithToken(User::factory()->coach()->create())->getJson(self::API.'/_test/staff-only')->assertOk();

        foreach (['player', 'customer'] as $role) {
            $this->app['auth']->forgetGuards();
            $this->assertApiError(
                $this->actingWithToken(User::factory()->{$role}()->create())->getJson(self::API.'/_test/staff-only'),
                403,
                'forbidden',
            );
        }
    }

    #[Test]
    public function lists_use_the_contract_pagination_meta(): void
    {
        User::factory()->count(5)->create();

        $this->getJson(self::API.'/_test/users?page=2&per_page=2')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertExactJson([
                'data' => $this->getJson(self::API.'/_test/users?page=2&per_page=2')->json('data'),
                'meta' => ['page' => 2, 'per_page' => 2, 'total' => 5, 'last_page' => 3],
            ]);
    }

    #[Test]
    public function idempotency_key_is_required_on_protected_routes(): void
    {
        $user = User::factory()->admin()->create();

        $this->assertApiError(
            $this->actingWithToken($user)->postJson(self::API.'/_test/pay', ['amount' => '100.00']),
            422,
            'idempotency_key_required',
        );
    }

    #[Test]
    public function the_same_key_and_payload_replays_without_executing_twice(): void
    {
        $user = User::factory()->admin()->create();
        $headers = ['Idempotency-Key' => 'pay-001'];

        $first = $this->actingWithToken($user)->postJson(self::API.'/_test/pay', ['amount' => '100.00'], $headers)->assertCreated();
        $second = $this->actingWithToken($user)->postJson(self::API.'/_test/pay', ['amount' => '100.00'], $headers)->assertCreated();

        $this->assertSame(1, $first->json('data.executions'));
        $this->assertSame($first->json(), $second->json());
        $second->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, IdempotencyKey::query()->count());
    }

    #[Test]
    public function reusing_a_key_with_a_different_payload_is_rejected(): void
    {
        $user = User::factory()->admin()->create();
        $headers = ['Idempotency-Key' => 'pay-002'];

        $this->actingWithToken($user)->postJson(self::API.'/_test/pay', ['amount' => '100.00'], $headers)->assertCreated();

        $this->assertApiError(
            $this->actingWithToken($user)->postJson(self::API.'/_test/pay', ['amount' => '999.00'], $headers),
            422,
            'idempotency_key_reused',
        );
    }

    #[Test]
    public function idempotency_keys_are_scoped_per_user(): void
    {
        $headers = ['Idempotency-Key' => 'same-key'];

        $this->actingWithToken(User::factory()->admin()->create())
            ->postJson(self::API.'/_test/pay', ['amount' => '1.00'], $headers)->assertJsonPath('data.executions', 1);

        $this->app['auth']->forgetGuards();
        $this->actingWithToken(User::factory()->admin()->create())
            ->postJson(self::API.'/_test/pay', ['amount' => '1.00'], $headers)->assertJsonPath('data.executions', 2);
    }

    #[Test]
    public function expired_idempotency_keys_are_pruned(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingWithToken($user)->postJson(self::API.'/_test/pay', ['amount' => '1.00'], ['Idempotency-Key' => 'old']);

        $this->travel(25)->hours();
        $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();

        $this->assertSame(0, IdempotencyKey::query()->count());
    }
}
