<?php

namespace Database\Factories;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '09'.fake()->unique()->numerify('########'),
            'password' => static::$password ??= Hash::make('password1'),
            'role' => UserRole::Customer,
            'status' => UserStatus::Active,
            'failed_login_attempts' => 0,
        ];
    }

    public function admin(): static
    {
        return $this->state(['role' => UserRole::Admin]);
    }

    public function coach(): static
    {
        return $this->state(['role' => UserRole::Coach]);
    }

    public function player(): static
    {
        return $this->state(['role' => UserRole::Player]);
    }

    public function customer(): static
    {
        return $this->state(['role' => UserRole::Customer]);
    }

    /** Created by staff, waiting for the activation code: no password yet. */
    public function invited(): static
    {
        return $this->state(['status' => UserStatus::Invited, 'password' => null]);
    }

    public function disabled(): static
    {
        return $this->state(['status' => UserStatus::Disabled]);
    }
}
