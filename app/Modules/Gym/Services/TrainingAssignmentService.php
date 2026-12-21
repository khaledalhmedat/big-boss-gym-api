<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Enums\ProgramRequestType;
use App\Modules\Gym\Events\TrainingProgramAssigned;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\MemberTrainingProgram;
use App\Modules\Gym\Repositories\TrainingAssignmentRepository;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * F08 — which program a player follows. One active assignment per player: a new one
 * closes the previous (its end_date becomes the new start_date).
 */
class TrainingAssignmentService
{
    public function __construct(
        private readonly TrainingAssignmentRepository $assignments,
        private readonly AuditLogger $audit,
        private readonly ProgramRequestService $programRequests,
    ) {}

    /** @return array{current: ?MemberTrainingProgram, history: list<MemberTrainingProgram>} */
    public function forPlayer(Member $player): array
    {
        $all = $this->assignments->forPlayer($player->id);
        $current = $all->firstWhere('active', true);

        return [
            'current' => $current,
            'history' => $all->reject(fn ($assignment) => $current !== null && $assignment->is($current))->values()->all(),
        ];
    }

    public function assign(Member $player, array $data): MemberTrainingProgram
    {
        return DB::transaction(function () use ($player, $data) {
            // With request_id, the player's pending training request becomes fulfilled (F11).
            if (isset($data['request_id'])) {
                $this->programRequests->fulfill((int) $data['request_id'], $player, ProgramRequestType::Training);
            }

            $this->assignments->closeActive($player->id, $data['start_date']);

            $assignment = $this->assignments->create([
                'member_id' => $player->id,
                'training_program_id' => (int) $data['training_program_id'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'] ?? null,
                'active' => true,
                'request_id' => $data['request_id'] ?? null,
                'assigned_by' => auth()->id(),
            ]);

            $this->audit->log('training.assigned', $player, ['program' => $assignment->program->name]);
            TrainingProgramAssigned::dispatch($assignment); // sent after the commit

            return $assignment;
        });
    }

    /** PATCH: change end_date and/or active. Re-activating one closes the others. */
    public function update(MemberTrainingProgram $assignment, array $data): MemberTrainingProgram
    {
        return DB::transaction(function () use ($assignment, $data) {
            if (($data['active'] ?? false) === true) {
                $this->assignments->closeActive($assignment->member_id, $assignment->start_date->toDateString(), $assignment->id);
            }

            return $this->assignments->update($assignment, $data);
        });
    }
}
