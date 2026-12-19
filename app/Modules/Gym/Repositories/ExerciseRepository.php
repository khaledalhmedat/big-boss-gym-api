<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\Exercise;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ExerciseRepository
{
    /** @param  array{q?: ?string, muscle?: ?string, equipment?: ?string, type?: ?string, active?: mixed}  $filters */
    public function paginate(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return Exercise::query()
            ->when($filters['q'] ?? null, fn (Builder $q, string $search) => $q->where('name', 'like', "%{$search}%"))
            // A muscle matches the primary muscle or one of the secondary ones.
            ->when($filters['muscle'] ?? null, fn (Builder $q, string $muscle) => $q->where(fn (Builder $w) => $w
                ->where('primary_muscle', $muscle)
                ->orWhere('secondary_muscles', 'like', '%'.json_encode($muscle).'%')))
            ->when($filters['equipment'] ?? null, fn (Builder $q, string $equipment) => $q->where('equipment', $equipment))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when(isset($filters['active']), fn (Builder $q) => $q->where('active', (bool) $filters['active']))
            ->orderBy('name')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findOrFail(int $id): Exercise
    {
        return Exercise::query()->findOrFail($id);
    }

    public function create(array $data): Exercise
    {
        return Exercise::query()->create($data);
    }

    public function update(Exercise $exercise, array $data): Exercise
    {
        $exercise->update($data);

        return $exercise;
    }
}
