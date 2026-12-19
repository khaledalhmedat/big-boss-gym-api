<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Enums\AppointmentStatus;
use App\Modules\Gym\Events\AppointmentSaved;
use App\Modules\Gym\Models\Appointment;
use App\Modules\Gym\Repositories\AppointmentRepository;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;

/**
 * F06 — appointments. A new one is "scheduled"; it can then be completed or cancelled,
 * once. Finished appointments cannot be edited (409 conflict).
 */
class AppointmentService
{
    public function __construct(private readonly AppointmentRepository $appointments) {}

    /** @param  array{player_id: int, trainer_id: int, date: string, time: string, type: string, notes?: ?string}  $data */
    public function create(array $data): Appointment
    {
        $appointment = $this->appointments->create($this->fields($data) + [
            'status' => AppointmentStatus::Scheduled,
            'created_by' => auth()->id(),
        ]);

        AppointmentSaved::dispatch($appointment, true);

        return $appointment;
    }

    public function update(Appointment $appointment, array $data): Appointment
    {
        $this->ensureScheduled($appointment);

        $appointment = $this->appointments->update($appointment, $this->fields($data));
        AppointmentSaved::dispatch($appointment, false);

        return $appointment;
    }

    public function changeStatus(Appointment $appointment, AppointmentStatus $status): Appointment
    {
        if ($appointment->status === $status) {
            return $appointment;
        }

        $this->ensureScheduled($appointment);

        $appointment = $this->appointments->update($appointment, ['status' => $status]);
        AppointmentSaved::dispatch($appointment, false);

        return $appointment;
    }

    private function ensureScheduled(Appointment $appointment): void
    {
        if ($appointment->status !== AppointmentStatus::Scheduled) {
            throw ApiException::of(ErrorCode::Conflict);
        }
    }

    private function fields(array $data): array
    {
        return [
            'member_id' => (int) $data['player_id'],
            'trainer_id' => (int) $data['trainer_id'],
            'date' => $data['date'],
            'time' => $data['time'].':00',
            'type' => $data['type'],
            'notes' => $data['notes'] ?? null,
        ];
    }
}
