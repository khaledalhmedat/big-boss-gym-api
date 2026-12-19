<?php

namespace App\Modules\Gym\Http\Requests\Tasks;

use App\Modules\Gym\Enums\TaskPriority;
use App\Modules\Gym\Enums\TaskStatus;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** GET /tasks?status=&assignee_id=&player_id=&priority=&page= */
class ListTasksRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(TaskStatus::class)],
            'assignee_id' => ['nullable', 'integer', 'min:1'],
            'player_id' => ['nullable', 'integer', 'min:1'],
            'priority' => ['nullable', Rule::enum(TaskPriority::class)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
