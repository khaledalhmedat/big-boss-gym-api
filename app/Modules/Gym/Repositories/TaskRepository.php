<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\User;
use App\Modules\Gym\Models\Task;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class TaskRepository
{
    private function tasks(): Builder
    {
        return Task::query()->with(['assignee:id,name', 'member:id,name']);
    }

    /** @param  array{status?: ?string, assignee_id?: ?int, player_id?: ?int, priority?: ?string}  $filters */
    public function paginate(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->tasks()
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['assignee_id'] ?? null, fn (Builder $q, int $id) => $q->where('assignee_id', $id))
            ->when($filters['player_id'] ?? null, fn (Builder $q, int $id) => $q->where('member_id', $id))
            ->when($filters['priority'] ?? null, fn (Builder $q, string $priority) => $q->where('priority', $priority))
            // Open tasks first, then by due date (tasks without a date last).
            ->orderByRaw("CASE WHEN status = 'done' THEN 1 ELSE 0 END")
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findOrFail(int $id): Task
    {
        return $this->tasks()->findOrFail($id);
    }

    public function create(array $data): Task
    {
        return Task::query()->create($data)->load(['assignee:id,name', 'member:id,name']);
    }

    public function update(Task $task, array $data): Task
    {
        $task->update($data);

        return $task->load(['assignee:id,name', 'member:id,name']);
    }

    /** Coaches and admins that are not disabled, for the assignee picker. */
    public function staff(): Collection
    {
        return User::query()
            ->whereIn('role', [UserRole::Admin, UserRole::Coach])
            ->where('status', '!=', UserStatus::Disabled)
            ->orderBy('name')
            ->get(['id', 'name', 'role']);
    }
}
