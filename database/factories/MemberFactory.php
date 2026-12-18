<?php

namespace Database\Factories;

use App\Modules\Gym\Enums\MemberAccountStatus;
use App\Modules\Gym\Enums\MemberStatus;
use App\Modules\Gym\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Member>
 */
class MemberFactory extends Factory
{
    protected $model = Member::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '09'.fake()->unique()->numerify('########'),
            'join_date' => now()->toDateString(),
            'status' => MemberStatus::Active,
            'account_status' => MemberAccountStatus::Pending,
        ];
    }
}
