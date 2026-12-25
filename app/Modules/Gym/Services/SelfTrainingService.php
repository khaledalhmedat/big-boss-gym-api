<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\TrainingProgram;
use App\Modules\Gym\Repositories\TrainingAssignmentRepository;
use App\Modules\Gym\Repositories\TrainingProgramRepository;
use App\Support\Audit\AuditLogger;
use App\Support\Time\GymClock;
use Illuminate\Support\Facades\DB;

/**
 * Self-training (update to F08/F09/F13): a player without a coach builds their own program.
 *
 * The program belongs to the player (owner_member_id), never shows in the club's list,
 * and becomes the player's current program right away, so staff see it under
 * /players/{id}/training-programs like any assigned program.
 */
class SelfTrainingService
{
    public function __construct(
        private readonly TrainingProgramRepository $programs,
        private readonly TrainingAssignmentRepository $assignments,
        private readonly AuditLogger $audit,
    ) {}

    public function createProgram(Member $player, array $data): TrainingProgram
    {
        return DB::transaction(function () use ($player, $data) {
            $program = $this->programs->create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'goal' => $data['goal'] ?? null,
                'level' => $data['level'] ?? 'beginner',
                'weeks' => (int) $data['weeks'],
                'active' => true,
                'owner_member_id' => $player->id,
            ]);

            // Becomes the current program: the previous one (if any) ends today.
            $today = GymClock::today();
            $this->assignments->closeActive($player->id, $today);
            $this->assignments->create([
                'member_id' => $player->id,
                'training_program_id' => $program->id,
                'start_date' => $today,
                'active' => true,
                'assigned_by' => auth()->id(),
            ]);

            // No notification: the player did this themselves.
            $this->audit->log('training.self_created', $player, ['program' => $program->name]);

            return $program;
        });
    }
}
