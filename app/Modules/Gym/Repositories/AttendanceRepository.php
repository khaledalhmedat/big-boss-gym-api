<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\Attendance;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class AttendanceRepository
{
    private function attendances(): Builder
    {
        return Attendance::query()->with(['member:id,name', 'recordedBy:id,name']);
    }

    public function existsFor(int $memberId, string $date): bool
    {
        return Attendance::query()->where('member_id', $memberId)->whereDate('date', $date)->exists();
    }

    public function create(array $data): Attendance
    {
        return Attendance::query()->create($data)->load(['member:id,name', 'recordedBy:id,name']);
    }

    /** One day, newest check-in first. */
    public function forDay(string $date, ?int $memberId, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->attendances()
            ->whereDate('date', $date)
            ->when($memberId, fn (Builder $q, int $id) => $q->where('member_id', $id))
            ->orderByDesc('time')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    /** One player's check-ins between two dates, newest first. */
    public function forPlayer(int $memberId, string $from, string $to, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->attendances()
            ->where('member_id', $memberId)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->orderByDesc('date')
            ->paginate(perPage: $perPage, page: $page);
    }

    /** @return list<int> day numbers of the month the player attended, e.g. [1, 2, 4] */
    public function daysFor(int $memberId, string $from, string $to): array
    {
        return Attendance::query()
            ->where('member_id', $memberId)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->orderBy('date')
            ->pluck('date')
            ->map(fn ($date) => (int) $date->format('j'))
            ->all();
    }
}
