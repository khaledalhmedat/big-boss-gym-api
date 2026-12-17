<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Enums\DevicePlatform;
use App\Modules\Core\Models\User;
use App\Modules\Core\Repositories\Contracts\DeviceTokenRepositoryInterface;

class DeviceTokenService
{
    public function __construct(private readonly DeviceTokenRepositoryInterface $tokens) {}

    public function register(User $user, string $token, DevicePlatform $platform): void
    {
        $this->tokens->upsertForUser($user, $token, $platform);
    }

    /** Idempotent: removing an unknown token (or someone else's) is a silent no-op. */
    public function remove(User $user, string $token): void
    {
        $this->tokens->deleteForUser($user, $token);
    }
}
