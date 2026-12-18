<?php

namespace App\Modules\Gym\Listeners;

use App\Modules\Core\Events\AccountActivated;
use App\Modules\Gym\Enums\MemberAccountStatus;
use App\Modules\Gym\Models\Member;

/** When a player activates the app account, their member row becomes account_status = active. */
class MarkMemberAccountActive
{
    public function handle(AccountActivated $event): void
    {
        Member::query()
            ->where('user_id', $event->user->id)
            ->update(['account_status' => MemberAccountStatus::Active]);
    }
}
