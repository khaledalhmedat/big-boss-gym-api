<?php

namespace App\Modules\Core\Repositories\Eloquent;

use App\Modules\Core\Enums\DevicePlatform;
use App\Modules\Core\Models\DeviceToken;
use App\Modules\Core\Models\User;
use App\Modules\Core\Repositories\Contracts\DeviceTokenRepositoryInterface;

class DeviceTokenRepository implements DeviceTokenRepositoryInterface
{
    public function upsertForUser(User $user, string $token, DevicePlatform $platform): DeviceToken
    {
        return DeviceToken::query()->updateOrCreate(
            ['token' => $token],
            [
                'user_id' => $user->getKey(),
                'platform' => $platform,
                'last_seen_at' => now(),
            ],
        );
    }

    public function deleteForUser(User $user, string $token): void
    {
        DeviceToken::query()
            ->where('user_id', $user->getKey())
            ->where('token', $token)
            ->delete();
    }

    public function deleteByToken(string $token): void
    {
        DeviceToken::query()->where('token', $token)->delete();
    }
}
