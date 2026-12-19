<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Appointment;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin Appointment */
class AppointmentResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'player' => ['id' => $this->member->id, 'name' => $this->member->name],
            'trainer' => ['id' => $this->trainer->id, 'name' => $this->trainer->name],
            'date' => $this->date($this->date),
            'time' => substr($this->time, 0, 5),
            'type' => $this->type->value,
            'status' => $this->status->value,
            'notes' => $this->notes,
        ];
    }
}
