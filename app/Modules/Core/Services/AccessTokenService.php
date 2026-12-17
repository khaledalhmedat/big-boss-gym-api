<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\User;
use App\Modules\Core\Repositories\Contracts\UserRepositoryInterface;
use Laravel\Sanctum\PersonalAccessToken;

/** Thin wrapper over Sanctum so services never touch token internals directly. */
class AccessTokenService
{
    public function __construct(private readonly UserRepositoryInterface $users) {}

    public function issue(User $user, string $deviceName): string
    {
        $days = config('api.auth.token_ttl_days');
        $expiresAt = $days ? now()->addDays((int) $days) : null;

        return $user->createToken(mb_substr($deviceName, 0, 255), ['*'], $expiresAt)->plainTextToken;
    }

    public function revokeCurrent(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    /** Sign out every other device, keeping the token that made this request. */
    public function revokeOthers(User $user): int
    {
        $current = $user->currentAccessToken();

        return $this->users->revokeTokens(
            $user,
            $current instanceof PersonalAccessToken ? (int) $current->getKey() : null,
        );
    }

    public function revokeAll(User $user): int
    {
        return $this->users->revokeTokens($user);
    }
}
