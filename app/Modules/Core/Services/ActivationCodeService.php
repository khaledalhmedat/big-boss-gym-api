<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Contracts\ActivationCodeGenerator;
use App\Modules\Core\DTOs\IssuedActivationCode;
use App\Modules\Core\Models\User;
use App\Modules\Core\Repositories\Contracts\ActivationCodeRepositoryInterface;
use App\Modules\Core\Repositories\Contracts\UserRepositoryInterface;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Issues and redeems the one-time codes that switch on coach/player accounts.
 *
 * Rules: 8 chars, valid 7 days, single use, bound to the user (hence to their phone),
 * 5 wrong tries lock the code for 15 minutes, a new code revokes the previous one,
 * and only an HMAC of the code is stored.
 */
class ActivationCodeService
{
    public function __construct(
        private readonly ActivationCodeRepositoryInterface $codes,
        private readonly UserRepositoryInterface $users,
        private readonly ActivationCodeGenerator $generator,
        private readonly AuditLogger $audit,
    ) {}

    /** Must be called inside the caller's transaction when creating the account (F02/F03). */
    public function issue(User $user, ?User $issuer = null): IssuedActivationCode
    {
        return DB::transaction(function () use ($user, $issuer) {
            // Serializes concurrent issues for the same user, so only one live code can exist.
            $this->users->lockForUpdate($user);
            $this->codes->revokePendingForUser($user->getKey());

            $plain = $this->generator->generate();
            $expiresAt = now()->addDays((int) config('api.activation.ttl_days'));

            $this->codes->create($user, $this->hash($plain), $expiresAt, $issuer);
            $this->audit->log('activation_code.issued', $user, actor: $issuer);

            return new IssuedActivationCode($plain, $expiresAt);
        });
    }

    public function revoke(User $user, ?User $actor = null): void
    {
        if ($this->codes->revokePendingForUser($user->getKey()) > 0) {
            $this->audit->log('activation_code.revoked', $user, actor: $actor);
        }
    }

    /**
     * Consume the user's live code. Must run inside a transaction opened by the caller,
     * which then finishes the activation. Wrong attempts are persisted even though the
     * caller's transaction is rolled back, because they are recorded on a separate path
     * (see recordFailure).
     *
     * @throws ApiException invalid_activation_code | activation_code_expired | activation_locked
     */
    public function redeem(User $user, string $plainCode): void
    {
        $code = $this->codes->findPendingForUser($user->getKey(), lock: true);

        if ($code === null) {
            throw ApiException::forField(ErrorCode::InvalidActivationCode, 'code');
        }

        if ($code->isLocked()) {
            throw $this->lockedException($code->locked_until->diffInSeconds(now(), true));
        }

        if (! hash_equals($code->code_hash, $this->hash($plainCode))) {
            throw new InvalidActivationAttempt($code);
        }

        // Expiry is revealed only to someone who already holds the right code.
        if ($code->isExpired()) {
            throw ApiException::forField(ErrorCode::ActivationCodeExpired, 'code');
        }

        $this->codes->markUsed($code);
    }

    /**
     * Persist a wrong attempt outside the (rolled back) activation transaction and
     * translate it into the error the client sees.
     */
    public function recordFailure(User $user, InvalidActivationAttempt $attempt): ApiException
    {
        $code = $this->codes->registerFailedAttempt(
            $attempt->activationCode->fresh(),
            (int) config('api.activation.max_attempts'),
            (int) config('api.activation.lock_minutes'),
        );

        if ($code->isLocked()) {
            $this->audit->log('activation_code.locked', $user, actor: $user);

            return $this->lockedException($code->locked_until->diffInSeconds(now(), true));
        }

        return ApiException::forField(ErrorCode::InvalidActivationCode, 'code');
    }

    private function lockedException(float|int $retryAfter): ApiException
    {
        return ApiException::forField(
            ErrorCode::ActivationLocked,
            'code',
            headers: ['Retry-After' => (string) max(1, (int) ceil($retryAfter))],
        );
    }

    private function hash(string $plainCode): string
    {
        $normalized = strtoupper(preg_replace('/[\s\-]/', '', $plainCode) ?? '');

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }
}
