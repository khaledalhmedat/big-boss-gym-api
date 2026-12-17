<?php

namespace App\Modules\Core\Repositories\Contracts;

use App\Modules\Core\Models\ActivationCode;
use App\Modules\Core\Models\User;
use Carbon\CarbonInterface;

interface ActivationCodeRepositoryInterface
{
    /** The single live (not used, not revoked) code of a user, row-locked when $lock is true. */
    public function findPendingForUser(int $userId, bool $lock = false): ?ActivationCode;

    public function create(User $user, string $codeHash, CarbonInterface $expiresAt, ?User $issuer): ActivationCode;

    /** Invalidate every live code of the user (regenerating a code cancels the previous one). */
    public function revokePendingForUser(int $userId): int;

    /**
     * Count a wrong code; at $maxAttempts the code is locked for $lockMinutes
     * and the counter starts over.
     */
    public function registerFailedAttempt(ActivationCode $code, int $maxAttempts, int $lockMinutes): ActivationCode;

    public function markUsed(ActivationCode $code): ActivationCode;
}
