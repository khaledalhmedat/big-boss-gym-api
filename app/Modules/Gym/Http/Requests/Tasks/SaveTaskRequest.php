<?php

namespace App\Modules\Gym\Http\Requests\Tasks;

use App\Modules\Gym\Enums\TaskPriority;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /tasks and PUT /tasks/{id} */
class SaveTaskRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            // Someone from GET /lookups/staff.
            'assignee_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->whereIn('role', ['coach', 'admin'])->whereNot('status', 'disabled'),
            ],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'priority' => ['nullable', Rule::enum(TaskPriority::class)],
            'player_id' => ['nullable', 'integer', Rule::exists('members', 'id')],
        ];
    }
}
