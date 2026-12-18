<?php

namespace Database\Seeders;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\ActivationCodeService;
use App\Modules\Gym\Enums\MemberAccountStatus;
use App\Modules\Gym\Models\Member;
use Illuminate\Database\Seeder;

/**
 * One test account per role (password: password1), a second coach, plus an invited
 * player whose activation code is printed to the console. Both players belong to the
 * first coach.
 */
class DemoUsersSeeder extends Seeder
{
    public function run(ActivationCodeService $codes): void
    {
        $accounts = [
            ['phone' => '0911111111', 'name' => 'Demo Coach', 'state' => 'coach'],
            ['phone' => '0955555555', 'name' => 'Second Coach', 'state' => 'coach'],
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

        // Coach profiles, and both demo players assigned to the first coach.
        foreach (User::query()->where('role', UserRole::Coach)->get() as $coach) {
            $coach->coachProfile()->firstOrCreate([], ['specialty' => 'Bodybuilding']);
        }

        $coach = User::query()->where('phone', '0911111111')->first();
        $player = User::query()->where('phone', '0922222222')->first();

        foreach ([[$player, MemberAccountStatus::Active], [$invited, MemberAccountStatus::Pending]] as [$user, $accountStatus]) {
            Member::query()->firstOrCreate(['user_id' => $user->id], [
                'coach_id' => $coach->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'join_date' => now()->toDateString(),
                'account_status' => $accountStatus,
            ]);
        }
    }
}
