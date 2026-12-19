<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Enums\TaskPriority;
use App\Modules\Gym\Enums\TaskStatus;
use App\Modules\Gym\Models\Task;
use App\Modules\Gym\Repositories\TaskRepository;

/** F18 — internal tasks. New tasks start as "new"; any status can follow any other. */
class TaskService
{
    public function __construct(private readonly TaskRepository $tasks) {}

    public function create(array $data): Task
    {
        return $this->tasks->create($this->fields($data) + [
            'status' => TaskStatus::New,
            'created_by' => auth()->id(),
        ]);
    }

    public function update(Task $task, array $data): Task
    {
        return $this->tasks->update($task, $this->fields($data));
    }

    public function changeStatus(Task $task, TaskStatus $status): Task
    {
        return $this->tasks->update($task, ['status' => $status]);
    }

    private function fields(array $data): array
    {
        return [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'assignee_id' => (int) $data['assignee_id'],
            'due_date' => $data['due_date'] ?? null,
            'priority' => $data['priority'] ?? TaskPriority::Medium->value,
            'member_id' => isset($data['player_id']) ? (int) $data['player_id'] : null,
        ];
    }
}
