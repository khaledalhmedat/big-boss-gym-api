<?php

namespace App\Modules\Gym\Http\Requests\Appointments;

use App\Modules\Gym\Enums\AppointmentStatus;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** GET /appointments?date=&from=&to=&status=&player_id=&trainer_id=&page= */
class ListAppointmentsRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', Rule::enum(AppointmentStatus::class)],
            'player_id' => ['nullable', 'integer', 'min:1'],
            'trainer_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
