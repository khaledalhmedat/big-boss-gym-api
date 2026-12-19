<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Core\Enums\UserRole;
use Illuminate\Http\Request;

/** GET /players/{id}: the player plus a count for each tab of the player screen. */
class PlayerDetailResource extends PlayerResource
{
    public function toArray(Request $request): array
    {
        $counts = [
            'subscriptions' => $this->subscriptions_count,
            'attendance' => $this->attendances_count,
            'appointments' => $this->appointments_count,
            'tasks' => $this->tasks_count,
            'measurements' => $this->measurements_count,
            'photos' => $this->photos_count,
            'workout_sessions' => $this->workout_sessions_count,
        ];

        // Payments are money: admins only.
        if ($request->user()?->hasRole(UserRole::Admin)) {
            $counts['payments'] = $this->payments_count;
        }

        return parent::toArray($request) + ['counts' => $counts];
    }
}
