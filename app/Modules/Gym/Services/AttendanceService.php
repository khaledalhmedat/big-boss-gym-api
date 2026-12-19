<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Models\Attendance;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Repositories\AttendanceRepository;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use App\Support\Time\GymClock;
use Illuminate\Database\UniqueConstraintViolationException;

/** F05 — check-in: once per player per day (gym's local date). */
class AttendanceService
{
    public function __construct(private readonly AttendanceRepository $attendances) {}

    public function checkIn(Member $player): Attendance
    {
        $now = GymClock::now();

        if ($this->attendances->existsFor($player->id, $now->toDateString())) {
            throw ApiException::of(ErrorCode::AlreadyCheckedIn);
        }

        try {
            return $this->attendances->create([
                'member_id' => $player->id,
                'date' => $now->toDateString(),
                'time' => $now->format('H:i:s'),
                'recorded_by' => auth()->id(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Two check-ins sent at the same moment: the database lets only one through.
            throw ApiException::of(ErrorCode::AlreadyCheckedIn);
        }
    }
}
