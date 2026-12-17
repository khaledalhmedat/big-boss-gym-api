<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\DTOs\UpdateProfileData;
use App\Modules\Core\Models\User;
use App\Modules\Core\Repositories\Contracts\UserRepositoryInterface;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** The signed-in user managing their own account (/me). */
class AccountService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly AccessTokenService $tokens,
        private readonly AuditLogger $audit,
        private readonly Hasher $hasher,
    ) {}

    public function updateProfile(User $user, UpdateProfileData $data): User
    {
        if ($this->users->phoneExists($data->phone, $user->getKey())) {
            throw ApiException::forField(ErrorCode::PhoneTaken, 'phone');
        }

        $phoneChanged = $user->phone !== $data->phone;

        try {
            return DB::transaction(function () use ($user, $data, $phoneChanged) {
                $old = $user->phone;
                $user = $this->users->update($user, ['name' => $data->name, 'phone' => $data->phone]);

                if ($phoneChanged) {
                    $this->audit->log('account.phone_changed', $user, ['from' => $old, 'to' => $data->phone]);
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiException::forField(ErrorCode::PhoneTaken, 'phone');
        }
    }

    /** Changing the password signs out every other device. */
    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if ($user->password === null || ! $this->hasher->check($currentPassword, $user->password)) {
            throw ApiException::forField(ErrorCode::InvalidCurrentPassword, 'current_password');
        }

        DB::transaction(function () use ($user, $newPassword) {
            $this->users->update($user, ['password' => $newPassword]);
            $revoked = $this->tokens->revokeOthers($user);

            $this->audit->log('account.password_changed', $user, ['revoked_tokens' => $revoked]);
        });
    }
}
