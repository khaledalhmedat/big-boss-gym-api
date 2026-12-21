<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\Food;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class FoodRepository
{
    public function paginate(?string $search, mixed $active, int $perPage, int $page): LengthAwarePaginator
    {
        return Food::query()
            ->when($search, fn (Builder $q, string $search) => $q->where('name', 'like', "%{$search}%"))
            ->when($active !== null, fn (Builder $q) => $q->where('active', (bool) $active))
            ->orderBy('name')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findOrFail(int $id): Food
    {
        return Food::query()->findOrFail($id);
    }

    public function create(array $data): Food
    {
        return Food::query()->create($data);
    }

    public function update(Food $food, array $data): Food
    {
        $food->update($data);

        return $food;
    }
}
