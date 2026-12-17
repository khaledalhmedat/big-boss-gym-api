<?php

namespace Database\Seeders;

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\ActivationCodeService;
use Illuminate\Database\Seeder;

/**
 * One test account per role (password: password1), plus an invited player whose
 * activation code is printed to the console.
 */
class DemoUsersSeeder extends Seeder
{
    public function run(ActivationCodeService $codes): void
    {
        $accounts = [
            ['phone' => '0911111111', 'name' => 'Demo Coach', 'state' => 'coach'],
            ['phone' => '0922222222', 'name' => 'Demo Player', 'state' => 'player'],
            ['phone' => '0933333333', 'name' => 'Demo Customer', 'state' => 'customer'],
        ];

        foreach ($accounts as $account) {
            if (! User::query()->where('phone', $account['phone'])->exists()) {
                User::factory()->{$account['state']}()->create([
                    'phone' => $account['phone'],
                    'name' => $account['name'],
                ]);
            }
        }

        $invited = User::query()->where('phone', '0944444444')->first()
            ?? User::factory()->player()->invited()->create(['phone' => '0944444444', 'name' => 'Invited Player']);

        if ($invited->isInvited()) {
            $issued = $codes->issue($invited);
            $this->command?->info("Invited player 0944444444 activation code: {$issued->code}");
        }
    }
}
