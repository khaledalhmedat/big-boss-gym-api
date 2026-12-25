<?php

namespace App\Modules\Gym\Services;

use App\Modules\Core\DTOs\IssuedActivationCode;
use App\Modules\Core\Services\ActivationCodeService;
use App\Modules\Gym\Enums\MemberStatus;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Repositories\PlayerRepository;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * F03 — admins and coaches manage players.
 *
 * - A new player gets an invited login account and a one-time activation code
 *   (8 chars, 7 days, bound to their phone). Redeeming it is F01's POST /auth/activate.
 * - A new code cancels the previous one.
 */
class PlayerService
{
    /** Audit actions shown in the player's timeline, with the icon name the app displays. */
    public const TIMELINE_ICONS = [
        'player.created' => 'user_plus',
        'player.updated' => 'edit',
        'player.coach_changed' => 'swap',
        'player.frozen' => 'pause',
        'player.unfrozen' => 'play',
        'activation_code.issued' => 'key',
        'activation_code.revoked' => 'key_off',
        'account.activated' => 'check',
        'account.phone_changed' => 'phone',
        'subscription.created' => 'card',
        'subscription.renewed' => 'refresh',
        'subscription.status_changed' => 'card',
        'payment.recorded' => 'cash',
        'training.assigned' => 'dumbbell',
        'training.self_created' => 'dumbbell',
        'nutrition.assigned' => 'food',
        'program_request.created' => 'request',
        'program_request.rejected' => 'close',
    ];

    public function __construct(
        private readonly PlayerRepository $players,
        private readonly ActivationCodeService $activationCodes,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, phone: string, coach_id?: ?int, join_date?: ?string}  $data
     * @return array{0: Member, 1: IssuedActivationCode}
     */
    public function create(array $data): array
    {
        $this->ensurePhoneIsFree($data['phone']);

        try {
            // Account, member row and code are created together, or not at all.
            [$player, $code] = DB::transaction(function () use ($data) {
                $player = $this->players->create($data);
                $code = $this->activationCodes->issue($player->user, auth()->user());
                $this->audit->log('player.created', $player);

                return [$player, $code];
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiException::forField(ErrorCode::PhoneTaken, 'phone');
        }

        return [$this->players->findOrFail($player->id), $code];
    }

    /** @param  array{name: string, phone: string, coach_id?: ?int}  $data */
    public function update(Member $player, array $data): Member
    {
        $this->ensurePhoneIsFree($data['phone'], $player);

        $oldCoachId = $player->coach_id;
        $newCoachId = isset($data['coach_id']) ? (int) $data['coach_id'] : null;

        try {
            DB::transaction(function () use ($player, $data, $oldCoachId, $newCoachId) {
                $this->players->update($player, $data);
                $this->audit->log('player.updated', $player);

                if ($oldCoachId !== $newCoachId) {
                    $this->audit->log('player.coach_changed', $player, ['from' => $oldCoachId, 'to' => $newCoachId]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ApiException::forField(ErrorCode::PhoneTaken, 'phone');
        }

        return $this->players->findOrFail($player->id);
    }

    public function changeStatus(Member $player, MemberStatus $status): Member
    {
        if ($player->status !== $status) {
            DB::transaction(function () use ($player, $status) {
                $this->players->setStatus($player, $status);
                $this->audit->log($status === MemberStatus::Frozen ? 'player.frozen' : 'player.unfrozen', $player);
            });
        }

        return $this->players->findOrFail($player->id);
    }

    /** Only for players who have not activated their account yet. */
    public function regenerateActivationCode(Member $player): IssuedActivationCode
    {
        if ($player->user === null || ! $player->user->isInvited()) {
            throw ApiException::of(ErrorCode::ActivationNotAllowed);
        }

        return $this->activationCodes->issue($player->user, auth()->user());
    }

    /** Cancels the unused code, if any. Safe to call twice. */
    public function revokeActivationCode(Member $player): void
    {
        if ($player->user !== null) {
            $this->activationCodes->revoke($player->user, auth()->user());
        }
    }

    public function timeline(Member $player, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->players->timeline($player, array_keys(self::TIMELINE_ICONS), $perPage, $page);
    }

    private function ensurePhoneIsFree(string $phone, ?Member $except = null): void
    {
        if ($this->players->phoneTaken($phone, $except)) {
            throw ApiException::forField(ErrorCode::PhoneTaken, 'phone');
        }
    }
}
