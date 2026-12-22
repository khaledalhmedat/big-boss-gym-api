<?php

namespace App\Modules\Gym\Listeners;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\NotificationService;
use App\Modules\Gym\Enums\AppointmentStatus;
use App\Modules\Gym\Events\AppointmentSaved;
use App\Modules\Gym\Events\NutritionPlanAssigned;
use App\Modules\Gym\Events\ProgramRequestCreated;
use App\Modules\Gym\Events\ProgramRequestRejected;
use App\Modules\Gym\Events\TrainingProgramAssigned;
use App\Modules\Gym\Models\Member;
use Illuminate\Events\Dispatcher;

/**
 * F12 — turns gym events into notifications. One method per event; the `type` and
 * `data` keys are the ones the app uses to open the right screen.
 */
class SendGymNotifications
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function subscribe(Dispatcher $events): array
    {
        return [
            AppointmentSaved::class => 'appointment',
            TrainingProgramAssigned::class => 'trainingAssigned',
            NutritionPlanAssigned::class => 'nutritionAssigned',
            ProgramRequestCreated::class => 'requestCreated',
            ProgramRequestRejected::class => 'requestRejected',
        ];
    }

    /** New, changed or cancelled appointment → the player. Completing one sends nothing. */
    public function appointment(AppointmentSaved $event): void
    {
        $appointment = $event->appointment->loadMissing('trainer');

        $kind = match (true) {
            $event->created => 'created',
            $appointment->status === AppointmentStatus::Cancelled => 'cancelled',
            $appointment->status === AppointmentStatus::Completed => null,
            default => 'updated',
        };

        if ($kind === null) {
            return;
        }

        $this->toPlayer($appointment->member_id, 'appointment', "appointment_{$kind}", [
            'type' => NotificationService::text('appointment_types.'.$appointment->type->value),
            'date' => $appointment->date->toDateString(),
            'time' => substr($appointment->time, 0, 5),
            'trainer' => $appointment->trainer->name,
        ], ['appointment_id' => $appointment->id]);
    }

    public function trainingAssigned(TrainingProgramAssigned $event): void
    {
        $assignment = $event->assignment->loadMissing('program');

        $this->toPlayer($assignment->member_id, 'training_assigned', 'training_assigned', ['program' => $assignment->program->name], [
            'program_id' => $assignment->training_program_id,
            'assignment_id' => $assignment->id,
        ]);
    }

    public function nutritionAssigned(NutritionPlanAssigned $event): void
    {
        $assignment = $event->assignment->loadMissing('plan');

        $this->toPlayer($assignment->member_id, 'nutrition_assigned', 'nutrition_assigned', ['plan' => $assignment->plan->name], [
            'plan_id' => $assignment->nutrition_plan_id,
            'assignment_id' => $assignment->id,
        ]);
    }

    /** A player asked for a program → every coach and admin. */
    public function requestCreated(ProgramRequestCreated $event): void
    {
        $request = $event->request->loadMissing('member');

        $staff = User::query()
            ->whereIn('role', [UserRole::Coach, UserRole::Admin])
            ->where('status', UserStatus::Active)
            ->get();

        $this->notifications->send(
            $staff,
            'program_request_created',
            NotificationService::text('program_request_created_title'),
            NotificationService::text('program_request_created_body', [
                'player' => $request->member->name,
                'type' => NotificationService::text('request_types.'.$request->type->value),
            ]),
            ['request_id' => $request->id, 'type' => $request->type->value],
        );
    }

    public function requestRejected(ProgramRequestRejected $event): void
    {
        $request = $event->request;

        $this->toPlayer($request->member_id, 'program_request_rejected', 'program_request_rejected', [
            'type' => NotificationService::text('request_types.'.$request->type->value),
            'reason' => (string) $request->reject_reason,
        ], ['request_id' => $request->id]);
    }

    /**
     * Reloads the player with their account (callers often hold a partial member row).
     * Players without an activated app account are skipped by the service.
     */
    private function toPlayer(int $memberId, string $type, string $textKey, array $replace, array $data): void
    {
        $player = Member::query()->with('user')->find($memberId);

        if ($player?->user === null) {
            return;
        }

        $this->notifications->send(
            $player->user,
            $type,
            NotificationService::text("{$textKey}_title"),
            NotificationService::text("{$textKey}_body", $replace),
            $data,
        );
    }
}
