<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AdminSeeder::class);

        // Demo accounts for every role, never in production.
        if (! app()->isProduction()) {
            $this->call([DemoUsersSeeder::class, GymDemoSeeder::class, ShopDemoSeeder::class, StoreDemoSeeder::class]);
        }
    }
}
