<?php

namespace App\Modules\Shop\Repositories;

use App\Modules\Core\Models\User;
use App\Modules\Shop\Models\Address;
use Illuminate\Database\Eloquent\Collection;

/** A user's address book. */
class AddressRepository
{
    /** Default address first, then the newest. */
    public function forUser(User $user): Collection
    {
        return Address::query()->where('user_id', $user->id)->orderByDesc('is_default')->orderByDesc('id')->get();
    }

    /** Someone else's address is a 404, so ids are not leaked. */
    public function findForUserOrFail(User $user, int $id): Address
    {
        return Address::query()->where('user_id', $user->id)->findOrFail($id);
    }

    public function hasAny(User $user): bool
    {
        return Address::query()->where('user_id', $user->id)->exists();
    }

    public function clearDefault(User $user, ?int $exceptId = null): void
    {
        Address::query()
            ->where('user_id', $user->id)
            ->when($exceptId, fn ($q, int $id) => $q->whereKeyNot($id))
            ->update(['is_default' => false]);
    }

    public function newest(User $user): ?Address
    {
        return Address::query()->where('user_id', $user->id)->orderByDesc('id')->first();
    }
}
