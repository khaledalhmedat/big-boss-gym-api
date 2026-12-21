<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\ProgramRequest;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin ProgramRequest */
class ProgramRequestResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'player' => ['id' => $this->member->id, 'name' => $this->member->name],
            'type' => $this->type->value,
            'goal' => $this->goal,
            'notes' => $this->notes,
            'status' => $this->status->value,
            'handled_by' => $this->handledBy ? ['id' => $this->handledBy->id, 'name' => $this->handledBy->name] : null,
            'reject_reason' => $this->reject_reason,
            'fulfilled_at' => $this->datetime($this->fulfilled_at),
            'created_at' => $this->datetime($this->created_at),
        ];
    }
}
