<?php

namespace App\Modules\Gym\Services;

use App\Modules\Core\DTOs\IssuedActivationCode;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\User;
use App\Modules\Core\Repositories\Contracts\UserRepositoryInterface;
use App\Modules\Core\Services\AccessTokenService;
use App\Modules\Core\Services\ActivationCodeService;
use App\Modules\Gym\Repositories\CoachRepository;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * F02 — the admin manages coaches.
 *
 * - A new coach starts as "invited" and gets a one-time activation code.
 * - Disabling a coach signs them out everywhere but keeps all their data.
 */
class CoachService
{
    public function __construct(
        private readonly CoachRepository $coaches,
        private readonly UserRepositoryInterface $users,
        private readonly ActivationCodeService $activationCodes,
        private readonly AccessTokenService $tokens,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, phone: string, specialty?: ?string, bio?: ?string}  $data
     * @return array{0: User, 1: IssuedActivationCode}
     */
    public function create(array $data): array
    {
        $this->ensurePhoneIsFree($data['phone']);

        try {
            // Account, profile and code are created together, or not at all.
            [$coach, $code] = DB::transaction(function () use ($data) {
                $coach = $this->coaches->create($data);
                $code = $this->activationCodes->issue($coach, auth()->user());
                $this->audit->log('coach.created', $coach);

                return [$coach, $code];
            });
        } catch (UniqueConstraintViolationException) {
            // Two requests with the same phone at the same moment.
            throw ApiException::forField(ErrorCode::PhoneTaken, 'phone');
        }

        return [$this->coaches->findOrFail($coach->id), $code];
    }

    /** @param  array{name: string, phone: string, specialty?: ?string, bio?: ?string}  $data */
    public function update(User $coach, array $data): User
    {
        $this->ensurePhoneIsFree($data['phone'], $coach->id);

        try {
            DB::transaction(function () use ($coach, $data) {
                $this->coaches->update($coach, $data);
                $this->audit->log('coach.updated', $coach);
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiException::forField(ErrorCode::PhoneTaken, 'phone');
        }

        return $this->coaches->findOrFail($coach->id);
    }

    /** $status is "active" or "disabled". */
    public function changeStatus(User $coach, string $status): User
    {
        if ($status === UserStatus::Disabled->value && ! $coach->isDisabled()) {
            DB::transaction(function () use ($coach) {
                $this->coaches->setStatus($coach, UserStatus::Disabled);
                $this->tokens->revokeAll($coach);
                $this->activationCodes->revoke($coach);
                $this->audit->log('coach.disabled', $coach);
            });
        }

        if ($status === UserStatus::Active->value && $coach->isDisabled()) {
            // A coach who never set a password goes back to "invited" and needs a new code.
            $newStatus = $coach->password === null ? UserStatus::Invited : UserStatus::Active;

            DB::transaction(function () use ($coach, $newStatus) {
                $this->coaches->setStatus($coach, $newStatus);
                $this->audit->log('coach.enabled', $coach);
            });
        }

        return $this->coaches->findOrFail($coach->id);
    }

    /** A new code cancels the previous one. Only for coaches who have not activated yet. */
    public function regenerateActivationCode(User $coach): IssuedActivationCode
    {
        if (! $coach->isInvited()) {
            throw ApiException::of(ErrorCode::ActivationNotAllowed);
        }

        return $this->activationCodes->issue($coach, auth()->user());
    }

    /** Moves all players of $from to $to. Returns the number of players moved. */
    public function reassignPlayers(User $from, User $to): int
    {
        return DB::transaction(function () use ($from, $to) {
            $moved = $this->coaches->movePlayers($from, $to);
            $this->audit->log('coach.players_reassigned', $from, ['to_coach_id' => $to->id, 'moved_count' => $moved]);

            return $moved;
        });
    }

    private function ensurePhoneIsFree(string $phone, ?int $exceptUserId = null): void
    {
        if ($this->users->phoneExists($phone, $exceptUserId)) {
            throw ApiException::forField(ErrorCode::PhoneTaken, 'phone');
        }
    }
}
