<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\Member;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Database access for coaches: users with role = coach, plus their coach_profiles row. */
class CoachRepository
{
    /** Every coach query starts here, so a non-coach id is simply "not found". */
    private function coaches(): Builder
    {
        return User::query()
            ->where('role', UserRole::Coach)
            ->with('coachProfile')
            ->withCount('coachedPlayers');
    }

    public function paginate(?string $search, ?string $status, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->coaches()
            ->when($search, function (Builder $query, string $search) {
                $query->where(fn (Builder $q) => $q
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%"));
            })
            ->when($status, fn (Builder $query, string $status) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findOrFail(int $id): User
    {
        return $this->coaches()->findOrFail($id);
    }

    public function findWithPlayersOrFail(int $id): User
    {
        return $this->coaches()
            ->with(['coachedPlayers' => fn ($query) => $query->orderBy('name')])
            ->findOrFail($id);
    }

    /** @param  array{name: string, phone: string, specialty?: ?string, bio?: ?string}  $data */
    public function create(array $data): User
    {
        $coach = new User(['name' => $data['name'], 'phone' => $data['phone']]);
        $coach->role = UserRole::Coach;
        $coach->status = UserStatus::Invited;
        $coach->save();

        $coach->coachProfile()->create([
            'specialty' => $data['specialty'] ?? null,
            'bio' => $data['bio'] ?? null,
        ]);

        return $coach;
    }

    /** @param  array{name: string, phone: string, specialty?: ?string, bio?: ?string}  $data */
    public function update(User $coach, array $data): void
    {
        $coach->update(['name' => $data['name'], 'phone' => $data['phone']]);

        $coach->coachProfile()->updateOrCreate([], [
            'specialty' => $data['specialty'] ?? null,
            'bio' => $data['bio'] ?? null,
        ]);
    }

    public function setStatus(User $coach, UserStatus $status): void
    {
        $coach->status = $status;
        $coach->save();
    }

    /** Moves every player of one coach to another and returns how many moved. */
    public function movePlayers(User $from, User $to): int
    {
        return Member::query()->where('coach_id', $from->id)->update(['coach_id' => $to->id]);
    }

    /** Short list for pickers: coaches that are not disabled. */
    public function lookup(): Collection
    {
        return User::query()
            ->where('role', UserRole::Coach)
            ->where('status', '!=', UserStatus::Disabled)
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
