<?php

namespace App\Modules\Core\Repositories\Contracts;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\User;
use App\Support\Repositories\Contracts\RepositoryInterface;

/**
 * @extends RepositoryInterface<User>
 */
interface UserRepositoryInterface extends RepositoryInterface
{
    public function findByPhone(string $phone): ?User;

    /** Re-read the user with a row lock (SELECT ... FOR UPDATE); call inside a transaction. */
    public function lockForUpdate(User $user): User;

    public function phoneExists(string $phone, ?int $exceptUserId = null): bool;

    /** Create a user; role/status are trusted values decided by the calling service. */
    public function createWithRole(array $attributes, UserRole $role, UserStatus $status): User;

    public function setStatus(User $user, UserStatus $status): User;

    /**
     * Count a wrong password; once $maxAttempts is reached the account is locked
     * for $lockMinutes and the counter starts over.
     */
    public function registerFailedLogin(User $user, int $maxAttempts, int $lockMinutes): User;

    public function registerSuccessfulLogin(User $user): User;

    /** Revoke every API token of the user, optionally keeping one (the caller's own). */
    public function revokeTokens(User $user, ?int $exceptTokenId = null): int;
}
