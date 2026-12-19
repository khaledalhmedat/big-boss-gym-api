<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Task;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin Task */
class TaskResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'assignee' => ['id' => $this->assignee->id, 'name' => $this->assignee->name],
            'due_date' => $this->date($this->due_date),
            'priority' => $this->priority->value,
            'status' => $this->status->value,
            'player' => $this->member ? ['id' => $this->member->id, 'name' => $this->member->name] : null,
        ];
    }
}
