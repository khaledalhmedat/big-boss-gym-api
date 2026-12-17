<?php

namespace App\Modules\Core\Repositories\Eloquent;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\User;
use App\Modules\Core\Repositories\Contracts\UserRepositoryInterface;
use App\Support\Repositories\BaseRepository;

/**
 * @extends BaseRepository<User>
 */
class UserRepository extends BaseRepository implements UserRepositoryInterface
{
    protected function model(): string
    {
        return User::class;
    }

    public function findByPhone(string $phone): ?User
    {
        return $this->query()->where('phone', $phone)->first();
    }

    public function lockForUpdate(User $user): User
    {
        return $this->query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
    }

    public function phoneExists(string $phone, ?int $exceptUserId = null): bool
    {
        return $this->query()
            ->where('phone', $phone)
            ->when($exceptUserId !== null, fn ($q) => $q->whereKeyNot($exceptUserId))
            ->exists();
    }

    public function createWithRole(array $attributes, UserRole $role, UserStatus $status): User
    {
        $user = new User($attributes);
        $user->role = $role;
        $user->status = $status;
        $user->save();

        return $user;
    }

    public function setStatus(User $user, UserStatus $status): User
    {
        $user->status = $status;
        $user->save();

        return $user;
    }

    public function registerFailedLogin(User $user, int $maxAttempts, int $lockMinutes): User
    {
        // Atomic increment so parallel brute-force requests cannot under-count.
        $this->query()->whereKey($user->getKey())->increment('failed_login_attempts');
        $user->refresh();

        if ($user->failed_login_attempts >= $maxAttempts) {
            $user->forceFill([
                'failed_login_attempts' => 0,
                'locked_until' => now()->addMinutes($lockMinutes),
            ])->save();
        }

        return $user;
    }

    public function registerSuccessfulLogin(User $user): User
    {
        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
        ])->save();

        return $user;
    }

    public function revokeTokens(User $user, ?int $exceptTokenId = null): int
    {
        return $user->tokens()
            ->when($exceptTokenId !== null, fn ($q) => $q->whereKeyNot($exceptTokenId))
            ->delete();
    }
}
