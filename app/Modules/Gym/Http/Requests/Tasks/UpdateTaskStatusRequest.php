<?php

namespace App\Modules\Gym\Http\Requests\Tasks;

use App\Modules\Gym\Enums\TaskStatus;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** PATCH /tasks/{id}/status */
class UpdateTaskStatusRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(TaskStatus::class)],
        ];
    }
}
