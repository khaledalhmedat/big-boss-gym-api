<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\Plan;
use Illuminate\Database\Eloquent\Collection;

class PlanRepository
{
    public function all(): Collection
    {
        return Plan::query()->orderByDesc('active')->orderBy('months')->orderBy('id')->get();
    }

    public function findOrFail(int $id): Plan
    {
        return Plan::query()->findOrFail($id);
    }

    public function create(array $data): Plan
    {
        return Plan::query()->create($data);
    }

    public function update(Plan $plan, array $data): Plan
    {
        $plan->update($data);

        return $plan;
    }
}
