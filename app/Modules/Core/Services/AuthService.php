<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\DTOs\ActivateAccountData;
use App\Modules\Core\DTOs\AuthResult;
use App\Modules\Core\DTOs\LoginData;
use App\Modules\Core\DTOs\RegisterData;
use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Events\AccountActivated;
use App\Modules\Core\Models\User;
use App\Modules\Core\Repositories\Contracts\UserRepositoryInterface;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class AuthService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly AccessTokenService $tokens,
        private readonly ActivationCodeService $activationCodes,
        private readonly AuditLogger $audit,
        private readonly Hasher $hasher,
    ) {}

    /**
     * Rules: 5 wrong passwords lock the account temporarily; an unknown phone and a
     * wrong password return the same error (no account enumeration); a disabled
     * account is reported only after the correct password is given.
     */
    public function login(LoginData $data): AuthResult
    {
        $user = $this->users->findByPhone($data->phone);

        if ($user === null) {
            // Burn the same CPU time as a real check so response timing does not reveal valid phones.
            $this->hasher->check($data->password, $this->dummyHash());

            throw $this->invalidCredentials();
        }

        if ($user->isLoginLocked()) {
            throw $this->accountLocked($user);
        }

        if ($user->password === null || ! $this->hasher->check($data->password, $user->password)) {
            $user = $this->users->registerFailedLogin(
                $user,
                (int) config('api.auth.max_login_attempts'),
                (int) config('api.auth.lock_minutes'),
            );

            if ($user->isLoginLocked()) {
                $this->audit->log('auth.locked', $user, actor: $user);

                throw $this->accountLocked($user);
            }

            throw $this->invalidCredentials();
        }

        if ($user->isDisabled()) {
            throw ApiException::of(ErrorCode::AccountDisabled);
        }

        $this->users->registerSuccessfulLogin($user);

        return new AuthResult($user, $this->tokens->issue($user, $data->deviceName));
    }

    /** Open self-registration always creates a `customer`; the role is never taken from input. */
    public function register(RegisterData $data): AuthResult
    {
        $this->ensurePhoneIsFree($data->phone);

        try {
            $user = DB::transaction(function () use ($data) {
                $user = $this->users->createWithRole(
                    ['name' => $data->name, 'phone' => $data->phone, 'password' => $data->password],
                    UserRole::Customer,
                    UserStatus::Active,
                );

                $this->audit->log('account.registered', $user, actor: $user);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Lost a race with a concurrent registration of the same phone.
            throw ApiException::forField(ErrorCode::PhoneTaken, 'phone');
        }

        return new AuthResult($user, $this->tokens->issue($user, $data->deviceName));
    }

    /**
     * A coach/player created by staff sets their password with the one-time code.
     * Everything (code consumption, password, status) commits atomically; a wrong
     * code is still counted towards the lock.
     */
    public function activate(ActivateAccountData $data): AuthResult
    {
        $user = $this->users->findByPhone($data->phone);

        if ($user === null || ! $user->isInvited() || ! $user->role->requiresActivation()) {
            throw ApiException::forField(ErrorCode::InvalidActivationCode, 'code');
        }

        try {
            DB::transaction(function () use ($user, $data) {
                $this->activationCodes->redeem($user, $data->code);

                $this->users->update($user, ['password' => $data->password]);
                $this->users->setStatus($user, UserStatus::Active);
                $this->users->registerSuccessfulLogin($user);

                $this->audit->log('account.activated', $user, actor: $user);

                AccountActivated::dispatch($user);
            });
        } catch (InvalidActivationAttempt $attempt) {
            throw $this->activationCodes->recordFailure($user, $attempt);
        }

        return new AuthResult($user, $this->tokens->issue($user, $data->deviceName));
    }

    public function logout(User $user): void
    {
        $this->tokens->revokeCurrent($user);
    }

    private function ensurePhoneIsFree(string $phone): void
    {
        if ($this->users->phoneExists($phone)) {
            throw ApiException::forField(ErrorCode::PhoneTaken, 'phone');
        }
    }

    private function invalidCredentials(): ApiException
    {
        return ApiException::forField(ErrorCode::InvalidCredentials, 'phone');
    }

    private function accountLocked(User $user): ApiException
    {
        $seconds = (int) ceil($user->locked_until->diffInSeconds(now(), true));

        return ApiException::of(ErrorCode::AccountLocked, headers: ['Retry-After' => (string) max(1, $seconds)]);
    }

    private function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= $this->hasher->make('timing-attack-mitigation');
    }
}
