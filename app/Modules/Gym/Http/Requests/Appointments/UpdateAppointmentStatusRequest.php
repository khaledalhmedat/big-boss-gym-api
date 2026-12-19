<?php

namespace App\Modules\Gym\Http\Requests\Appointments;

use App\Modules\Gym\Enums\AppointmentStatus;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** PATCH /appointments/{id}/status */
class UpdateAppointmentStatusRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(AppointmentStatus::class)],
        ];
    }
}
