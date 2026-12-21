<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\User;
use App\Modules\Gym\Enums\MemberAccountStatus;
use App\Modules\Gym\Enums\MemberStatus;
use App\Modules\Gym\Models\Member;
use App\Support\Audit\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** Database access for players: a members row plus the player's users row (role = player). */
class PlayerRepository
{
    private function players(): Builder
    {
        return Member::query()->with(['coach:id,name', 'user:id,status', 'currentSubscription']);
    }

    public function paginate(?string $search, ?int $coachId, ?string $accountStatus, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->players()
            ->when($search, function (Builder $query, string $search) {
                $query->where(fn (Builder $q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%"));
            })
            ->when($coachId, fn (Builder $query, int $coachId) => $query->where('coach_id', $coachId))
            ->when($accountStatus, fn (Builder $query, string $status) => $query->where('account_status', $status))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findOrFail(int $id): Member
    {
        return $this->players()->findOrFail($id);
    }

    /** The member row of a player's login account (null if there is none). */
    public function findByUser(User $user): ?Member
    {
        return Member::query()->where('user_id', $user->id)->first();
    }

    /** For GET /players/{id}: one number per tab of the player screen. */
    public function findWithCountsOrFail(int $id): Member
    {
        return $this->players()
            ->withCount(['subscriptions', 'payments', 'attendances', 'appointments', 'tasks', 'measurements', 'photos', 'workoutSessions'])
            ->findOrFail($id);
    }

    /** True if a user or a player other than $except already has this phone. */
    public function phoneTaken(string $phone, ?Member $except = null): bool
    {
        $userTaken = User::query()
            ->where('phone', $phone)
            ->when($except?->user_id, fn (Builder $q, int $userId) => $q->whereKeyNot($userId))
            ->exists();

        $memberTaken = Member::query()
            ->where('phone', $phone)
            ->when($except, fn (Builder $q, Member $member) => $q->whereKeyNot($member->id))
            ->exists();

        return $userTaken || $memberTaken;
    }

    /**
     * Creates the player's login account (invited, no password yet) and the member row.
     *
     * @param  array{name: string, phone: string, coach_id?: ?int, join_date?: ?string}  $data
     */
    public function create(array $data): Member
    {
        $user = new User(['name' => $data['name'], 'phone' => $data['phone']]);
        $user->role = UserRole::Player;
        $user->status = UserStatus::Invited;
        $user->save();

        $player = Member::query()->create([
            'user_id' => $user->id,
            'coach_id' => $data['coach_id'] ?? null,
            'name' => $data['name'],
            'phone' => $data['phone'],
            'join_date' => $data['join_date'] ?? now()->toDateString(),
            'status' => MemberStatus::Active,
            'account_status' => MemberAccountStatus::Pending,
        ]);

        return $player->setRelation('user', $user);
    }

    /** @param  array{name: string, phone: string, coach_id?: ?int}  $data */
    public function update(Member $player, array $data): void
    {
        $player->update([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'coach_id' => $data['coach_id'] ?? null,
        ]);

        // users.name/phone too, so the player logs in with the new phone.
        $player->user?->update(['name' => $data['name'], 'phone' => $data['phone']]);
    }

    public function setStatus(Member $player, MemberStatus $status): void
    {
        $player->update(['status' => $status]);
    }

    /** Audit entries about this player (member row) or their login account, newest first. */
    public function timeline(Member $player, array $actions, int $perPage, int $page): LengthAwarePaginator
    {
        return AuditLog::query()
            ->whereIn('action', $actions)
            ->where(function (Builder $query) use ($player) {
                $query->where(fn (Builder $q) => $q
                    ->where('subject_type', $player->getMorphClass())
                    ->where('subject_id', $player->id));

                if ($player->user_id !== null) {
                    $query->orWhere(fn (Builder $q) => $q
                        ->where('subject_type', (new User)->getMorphClass())
                        ->where('subject_id', $player->user_id));
                }
            })
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }
}
