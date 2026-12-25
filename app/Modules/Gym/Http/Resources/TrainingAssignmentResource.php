<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\MemberTrainingProgram;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * A program assigned to a player. `id` is the assignment id (for PATCH /member-training-programs/{id}).
 *
 * @mixin MemberTrainingProgram
 */
class TrainingAssignmentResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'program' => [
                'id' => $this->program->id,
                'name' => $this->program->name,
                'description' => $this->program->description,
                'goal' => $this->program->goal,
                'level' => $this->program->level->value,
                'weeks' => $this->program->weeks,
                ...$this->program->originFields(),
            ],
            'start_date' => $this->date($this->start_date),
            'end_date' => $this->date($this->end_date),
            'active' => $this->active,
            'request_id' => $this->request_id,
        ];
    }
}
