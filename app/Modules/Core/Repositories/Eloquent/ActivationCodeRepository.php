<?php

namespace App\Modules\Core\Repositories\Eloquent;

use App\Modules\Core\Models\ActivationCode;
use App\Modules\Core\Models\User;
use App\Modules\Core\Repositories\Contracts\ActivationCodeRepositoryInterface;
use Carbon\CarbonInterface;

class ActivationCodeRepository implements ActivationCodeRepositoryInterface
{
    public function findPendingForUser(int $userId, bool $lock = false): ?ActivationCode
    {
        return ActivationCode::query()
            ->where('user_id', $userId)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->latest('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->first();
    }

    public function create(User $user, string $codeHash, CarbonInterface $expiresAt, ?User $issuer): ActivationCode
    {
        return ActivationCode::query()->create([
            'user_id' => $user->getKey(),
            'code_hash' => $codeHash,
            'expires_at' => $expiresAt,
            'created_by' => $issuer?->getKey(),
        ]);
    }

    public function revokePendingForUser(int $userId): int
    {
        return ActivationCode::query()
            ->where('user_id', $userId)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    public function registerFailedAttempt(ActivationCode $code, int $maxAttempts, int $lockMinutes): ActivationCode
    {
        $attempts = $code->failed_attempts + 1;

        $code->forceFill($attempts >= $maxAttempts
            ? ['failed_attempts' => 0, 'locked_until' => now()->addMinutes($lockMinutes)]
            : ['failed_attempts' => $attempts]
        )->save();

        return $code;
    }

    public function markUsed(ActivationCode $code): ActivationCode
    {
        $code->forceFill([
            'used_at' => now(),
            'failed_attempts' => 0,
            'locked_until' => null,
        ])->save();

        return $code;
    }
}
