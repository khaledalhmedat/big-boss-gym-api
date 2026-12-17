<?php

namespace App\Modules\Core\Repositories\Contracts;

use App\Modules\Core\Enums\DevicePlatform;
use App\Modules\Core\Models\DeviceToken;
use App\Modules\Core\Models\User;

interface DeviceTokenRepositoryInterface
{
    /**
     * Register (or move) a device token to the given user. A device token
     * belongs to exactly one user: if someone else logs in on the same phone
     * the token is re-assigned, so pushes never reach the previous account.
     */
    public function upsertForUser(User $user, string $token, DevicePlatform $platform): DeviceToken;

    public function deleteForUser(User $user, string $token): void;

    /** Used by FCM delivery (F12) when Firebase reports a token as invalid. */
    public function deleteByToken(string $token): void;
}
