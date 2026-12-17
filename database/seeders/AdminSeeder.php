<?php

namespace Database\Seeders;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\User;
use App\Support\Phone\PhoneNumber;
use Illuminate\Database\Seeder;
use RuntimeException;

/** The first admin. Credentials come from the environment, never from code. */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $phone = PhoneNumber::normalize((string) env('SEED_ADMIN_PHONE', '0900000000'));
        $password = env('SEED_ADMIN_PASSWORD');

        if (app()->isProduction() && ! $password) {
            throw new RuntimeException('Set SEED_ADMIN_PASSWORD before seeding production.');
        }

        $admin = User::query()->firstOrNew(['phone' => $phone]);
        $admin->forceFill([
            'name' => env('SEED_ADMIN_NAME', 'Big Boss Admin'),
            'role' => UserRole::Admin,
            'status' => UserStatus::Active,
        ]);

        if (! $admin->exists) {
            $admin->password = $password ?: 'admin12345';
        }

        $admin->save();
    }
}
