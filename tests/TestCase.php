<?php

namespace Tests;

use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected const API = '/api/v1';

    /** Authenticate with a real Sanctum token (not actingAs) so token revocation is exercised. */
    protected function actingWithToken(User $user, string $device = 'test-device'): static
    {
        return $this->withToken($user->createToken($device)->plainTextToken);
    }

    /**
     * Each test request is a fresh request: forget the user resolved by the previous
     * one, as a real server would. Without this, Sanctum keeps the first user for
     * the whole test.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    protected function assertApiError(TestResponse $response, int $status, string $code): TestResponse
    {
        return $response->assertStatus($status)
            ->assertJsonStructure(['message', 'code', 'errors'])
            ->assertJsonPath('code', $code);
    }
}
