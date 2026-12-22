<?php

namespace App\Modules\Shop\Services;

use App\Modules\Core\Models\User;
use App\Modules\Shop\Models\Address;
use App\Modules\Shop\Repositories\AddressRepository;
use Illuminate\Support\Facades\DB;

/**
 * F14 — the user's addresses. One default per user:
 * the first address becomes the default, and marking one as default unmarks the others.
 */
class AddressService
{
    public function __construct(private readonly AddressRepository $addresses) {}

    public function create(User $user, array $data): Address
    {
        return DB::transaction(function () use ($user, $data) {
            $default = ! empty($data['is_default']) || ! $this->addresses->hasAny($user);

            if ($default) {
                $this->addresses->clearDefault($user);
            }

            return Address::query()->create(['user_id' => $user->id, 'is_default' => $default] + $data);
        });
    }

    public function update(Address $address, array $data): Address
    {
        return DB::transaction(function () use ($address, $data) {
            if (! empty($data['is_default'])) {
                $this->addresses->clearDefault($address->user, exceptId: $address->id);
            }

            $address->fill($data)->save();

            return $address;
        });
    }

    /** Orders keep their own copy of the address, so deleting it is always safe. */
    public function delete(Address $address): void
    {
        DB::transaction(function () use ($address) {
            $address->delete();

            if ($address->is_default) {
                $this->addresses->newest($address->user)?->update(['is_default' => true]);
            }
        });
    }
}
