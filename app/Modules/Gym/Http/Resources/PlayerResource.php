<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Member;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "player" object.
 *
 * @mixin Member
 */
class PlayerResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->name,
            'phone' => $this->phone,
            'join_date' => $this->date($this->join_date),
            'status' => $this->status->value,
            'account_status' => $this->account_status->value,
            'coach' => $this->coach ? ['id' => $this->coach->id, 'name' => $this->coach->name] : null,
            // { status, end_date } of the current subscription. Always null until F04 (subscriptions).
            'subscription' => null,
        ];
    }
}
