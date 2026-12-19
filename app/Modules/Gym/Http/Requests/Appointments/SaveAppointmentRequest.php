<?php

namespace App\Modules\Gym\Http\Requests\Appointments;

use App\Modules\Gym\Enums\AppointmentType;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /appointments and PUT /appointments/{id} */
class SaveAppointmentRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'player_id' => ['required', 'integer', Rule::exists('members', 'id')],
            // The trainer is a coach or an admin whose account is not disabled.
            'trainer_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->whereIn('role', ['coach', 'admin'])->whereNot('status', 'disabled'),
            ],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'type' => ['required', Rule::enum(AppointmentType::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
