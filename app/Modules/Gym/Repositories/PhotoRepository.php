<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\ProgressPhoto;
use Illuminate\Database\Eloquent\Collection;

class PhotoRepository
{
    /** A player's photos, newest first. */
    public function forPlayer(int $memberId): Collection
    {
        return ProgressPhoto::query()
            ->where('member_id', $memberId)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();
    }

    public function findOrFail(int $id): ProgressPhoto
    {
        return ProgressPhoto::query()->findOrFail($id);
    }

    public function create(array $data): ProgressPhoto
    {
        return ProgressPhoto::query()->create($data);
    }

    public function delete(ProgressPhoto $photo): void
    {
        $photo->delete();
    }
}
