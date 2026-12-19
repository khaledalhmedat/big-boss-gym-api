<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Attendance;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin Attendance */
class AttendanceResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'player' => ['id' => $this->member->id, 'name' => $this->member->name],
            'date' => $this->date($this->date),
            'time' => substr($this->time, 0, 5),
            'recorded_by' => $this->recordedBy ? ['id' => $this->recordedBy->id, 'name' => $this->recordedBy->name] : null,
        ];
    }
}
