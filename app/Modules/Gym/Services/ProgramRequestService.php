<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Enums\ProgramRequestStatus;
use App\Modules\Gym\Enums\ProgramRequestType;
use App\Modules\Gym\Events\ProgramRequestCreated;
use App\Modules\Gym\Events\ProgramRequestRejected;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\ProgramRequest;
use App\Modules\Gym\Repositories\ProgramRequestRepository;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * F11 — program requests.
 *
 * - A player has at most one pending request per type (409 already_pending_request).
 * - Reject needs a reason (422 reason_required) and only works on pending (409 conflict).
 * - There is no "fulfil" endpoint: assigning a program (F08) or nutrition plan (F10) with
 *   request_id fulfils it, through fulfill() below.
 */
class ProgramRequestService
{
    public function __construct(
        private readonly ProgramRequestRepository $requests,
        private readonly AuditLogger $audit,
    ) {}

    public function create(Member $player, array $data): ProgramRequest
    {
        $type = ProgramRequestType::from($data['type']);

        return DB::transaction(function () use ($player, $data, $type) {
            // Lock the player's row so two taps cannot create two pending requests.
            Member::query()->whereKey($player->id)->lockForUpdate()->first();

            if ($this->requests->hasPending($player->id, $type)) {
                throw ApiException::of(ErrorCode::AlreadyPendingRequest);
            }

            $request = $this->requests->create([
                'member_id' => $player->id,
                'type' => $type,
                'goal' => $data['goal'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => ProgramRequestStatus::Pending,
            ]);

            $this->audit->log('program_request.created', $player, ['request_id' => $request->id, 'type' => $type->value]);
            ProgramRequestCreated::dispatch($request);

            return $request;
        });
    }

    public function reject(ProgramRequest $request, ?string $reason): ProgramRequest
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            throw ApiException::forField(ErrorCode::ReasonRequired, 'reason');
        }

        return DB::transaction(function () use ($request, $reason) {
            $request = $this->requests->lock($request->id);

            if (! $request->isPending()) {
                throw ApiException::of(ErrorCode::Conflict);
            }

            $request = $this->requests->update($request, [
                'status' => ProgramRequestStatus::Rejected,
                'handled_by' => auth()->id(),
                'reject_reason' => $reason,
            ]);

            $this->audit->log('program_request.rejected', $request->member, ['request_id' => $request->id]);
            ProgramRequestRejected::dispatch($request);

            return $request;
        });
    }

    /**
     * Marks the request fulfilled. Called inside the assignment's transaction, so a
     * refused request also cancels the assignment.
     *
     * @throws ApiException 422 when the request is not this player's, not this type, or not pending
     */
    public function fulfill(int $requestId, Member $player, ProgramRequestType $type): void
    {
        $request = $this->requests->lock($requestId);

        if ($request === null || $request->member_id !== $player->id || $request->type !== $type || ! $request->isPending()) {
            throw ApiException::forField(ErrorCode::ValidationFailed, 'request_id', __('errors.invalid_program_request'));
        }

        $this->requests->update($request, [
            'status' => ProgramRequestStatus::Fulfilled,
            'handled_by' => auth()->id(),
            'fulfilled_at' => now(),
        ]);
    }
}
