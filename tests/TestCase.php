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

    protected function assertApiError(TestResponse $response, int $status, string $code): TestResponse
    {
        return $response->assertStatus($status)
            ->assertJsonStructure(['message', 'code', 'errors'])
            ->assertJsonPath('code', $code);
    }
}
