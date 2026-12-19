<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\Measurement;
use App\Modules\Gym\Models\Member;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class MeasurementRepository
{
    /** Players that have measurements, each with their latest one (GET /measurements). */
    public function latestPerPlayer(?string $search, int $perPage, int $page): LengthAwarePaginator
    {
        return Member::query()
            ->select(['id', 'name'])
            ->has('measurements')
            ->with('latestMeasurement')
            ->when($search, fn (Builder $q, string $search) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(perPage: $perPage, page: $page);
    }

    /** All of a player's measurements, newest first. */
    public function forPlayer(int $memberId): Collection
    {
        return Measurement::query()
            ->where('member_id', $memberId)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();
    }

    public function create(array $data): Measurement
    {
        return Measurement::query()->create($data);
    }
}
