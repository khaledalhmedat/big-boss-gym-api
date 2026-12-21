<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Enums\ProgramRequestStatus;
use App\Modules\Gym\Enums\ProgramRequestType;
use App\Modules\Gym\Models\ProgramRequest;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ProgramRequestRepository
{
    private function requests(): Builder
    {
        return ProgramRequest::query()->with(['member:id,name', 'handledBy:id,name']);
    }

    /** @param  array{status?: ?string, type?: ?string, player_id?: ?int}  $filters */
    public function paginate(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->requests()
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($filters['player_id'] ?? null, fn (Builder $q, int $id) => $q->where('member_id', $id))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findOrFail(int $id): ProgramRequest
    {
        return $this->requests()->findOrFail($id);
    }

    /** Re-reads the row with a lock, so it cannot be handled twice at the same moment. */
    public function lock(int $id): ?ProgramRequest
    {
        return $this->requests()->lockForUpdate()->find($id);
    }

    public function hasPending(int $memberId, ProgramRequestType $type): bool
    {
        return ProgramRequest::query()
            ->where('member_id', $memberId)
            ->where('type', $type)
            ->where('status', ProgramRequestStatus::Pending)
            ->exists();
    }

    public function create(array $data): ProgramRequest
    {
        return ProgramRequest::query()->create($data)->load(['member:id,name', 'handledBy:id,name']);
    }

    public function update(ProgramRequest $request, array $data): ProgramRequest
    {
        $request->update($data);

        return $request->load(['member:id,name', 'handledBy:id,name']);
    }
}
