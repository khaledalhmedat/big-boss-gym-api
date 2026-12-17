<?php

namespace Tests\Feature\Core;

use App\Modules\Core\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    private function register(array $overrides = [])
    {
        return $this->postJson(self::API.'/auth/register', array_merge([
            'name' => 'Sami Customer',
            'phone' => '0999123456',
            'password' => 'secret123',
        ], $overrides));
    }

    #[Test]
    public function a_guest_registers_as_a_customer(): void
    {
        $this->register()->assertCreated()
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'phone', 'role', 'status', 'permissions']]])
            ->assertJsonPath('data.user.role', 'customer')
            ->assertJsonPath('data.user.status', 'active');

        $user = User::query()->where('phone', '0999123456')->firstOrFail();
        $this->assertNotSame('secret123', $user->password);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.registered', 'subject_id' => $user->id]);
    }

    #[Test]
    public function the_role_cannot_be_chosen_by_the_client(): void
    {
        $this->register(['role' => 'admin', 'status' => 'active'])->assertCreated()
            ->assertJsonPath('data.user.role', 'customer');
    }

    #[Test]
    public function a_taken_phone_returns_phone_taken(): void
    {
        User::factory()->create(['phone' => '0999123456']);

        $this->assertApiError($this->register(['phone' => '0999 123 456']), 422, 'phone_taken')
            ->assertJsonValidationErrors(['phone']);

        $this->assertSame(1, User::query()->count());
    }

    #[Test]
    public function the_password_must_be_strong_enough(): void
    {
        $this->assertApiError($this->register(['password' => 'short']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['password']);

        $this->assertApiError($this->register(['password' => 'onlyletters']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['password']);
    }

    #[Test]
    public function the_phone_format_is_validated(): void
    {
        $this->assertApiError($this->register(['phone' => 'abc']), 422, 'validation_failed')
            ->assertJsonValidationErrors(['phone']);
    }

    #[Test]
    public function validation_messages_are_arabic_when_requested(): void
    {
        $response = $this->postJson(self::API.'/auth/register', [], ['Accept-Language' => 'ar']);

        $this->assertApiError($response, 422, 'validation_failed');
        $this->assertSame('الحقل الاسم مطلوب.', $response->json('errors.name.0'));
        $response->assertHeader('Content-Language', 'ar');
    }
}
