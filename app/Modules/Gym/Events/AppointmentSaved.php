<?php

namespace App\Modules\Gym\Events;

use App\Modules\Gym\Models\Appointment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An appointment was created or changed. F12 (notifications) listens to this to send
 * the player an "appointment" notification.
 */
class AppointmentSaved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Appointment $appointment,
        public readonly bool $created,
    ) {}
}
