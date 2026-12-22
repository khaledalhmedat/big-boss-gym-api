<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\Appointment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class AppointmentRepository
{
    private function appointments(): Builder
    {
        return Appointment::query()->with(['member:id,name', 'trainer:id,name']);
    }

    /** @param  array{date?: ?string, from?: ?string, to?: ?string, status?: ?string, player_id?: ?int, trainer_id?: ?int}  $filters */
    public function paginate(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->appointments()
            ->when($filters['date'] ?? null, fn (Builder $q, string $date) => $q->whereDate('date', $date))
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->whereDate('date', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->whereDate('date', '<=', $to))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['player_id'] ?? null, fn (Builder $q, int $id) => $q->where('member_id', $id))
            ->when($filters['trainer_id'] ?? null, fn (Builder $q, int $id) => $q->where('trainer_id', $id))
            ->orderByDesc('date')
            ->orderByDesc('time')
            ->paginate(perPage: $perPage, page: $page);
    }

    /** The next scheduled appointments from today on, soonest first. */
    public function upcomingFor(int $memberId, string $today, int $limit): Collection
    {
        return $this->appointments()
            ->where('member_id', $memberId)
            ->where('status', 'scheduled')
            ->whereDate('date', '>=', $today)
            ->orderBy('date')
            ->orderBy('time')
            ->limit($limit)
            ->get();
    }

    public function findOrFail(int $id): Appointment
    {
        return $this->appointments()->findOrFail($id);
    }

    public function create(array $data): Appointment
    {
        return Appointment::query()->create($data)->load(['member:id,name', 'trainer:id,name']);
    }

    public function update(Appointment $appointment, array $data): Appointment
    {
        $appointment->update($data);

        return $appointment->load(['member:id,name', 'trainer:id,name']);
    }
}
