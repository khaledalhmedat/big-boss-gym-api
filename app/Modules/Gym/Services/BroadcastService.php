<?php

namespace App\Modules\Gym\Services;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Enums\UserStatus;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\NotificationService;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** F12 — the admin sends one message to a group of users. */
class BroadcastService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    /** @return int how many users received it */
    public function send(array $data): int
    {
        $recipients = $this->audience($data['audience'], $data['coach_id'] ?? null, $data['user_ids'] ?? []);

        return DB::transaction(function () use ($data, $recipients) {
            $count = $this->notifications->send($recipients, 'broadcast', $data['title'], $data['body']);
            $this->audit->log('notification.broadcast', null, ['audience' => $data['audience'], 'recipients' => $count]);

            return $count;
        });
    }

    private function audience(string $audience, ?int $coachId, array $userIds): Collection
    {
        $active = User::query()->where('status', UserStatus::Active);

        return match ($audience) {
            'all_players' => $active->where('role', UserRole::Player)->get(),
            'coach_players' => $active->where('role', UserRole::Player)
                ->whereIn('id', fn ($q) => $q->select('user_id')->from('members')
                    ->whereNotNull('user_id')
                    ->when($coachId, fn ($q) => $q->where('coach_id', $coachId), fn ($q) => $q->whereNotNull('coach_id')))
                ->get(),
            default => $active->whereIn('id', $userIds)->get(),
        };
    }
}
