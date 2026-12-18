<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Services\PlayerService;
use App\Support\Audit\AuditLog;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * One line of the player's timeline, built from an audit_logs row.
 *
 * @mixin AuditLog
 */
class TimelineEntryResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => $this->action,
            'icon' => PlayerService::TIMELINE_ICONS[$this->action] ?? 'info',
            'text' => __('timeline.'.$this->action),
            'at' => $this->datetime($this->created_at),
        ];
    }
}
