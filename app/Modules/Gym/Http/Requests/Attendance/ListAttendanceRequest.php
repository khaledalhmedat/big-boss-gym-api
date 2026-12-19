<?php

namespace App\Modules\Gym\Http\Requests\Attendance;

use App\Support\Http\Requests\ApiFormRequest;

/** GET /attendance?date=&player_id=&page= and GET /players/{id}/attendance?month=&page= */
class ListAttendanceRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
            'player_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
