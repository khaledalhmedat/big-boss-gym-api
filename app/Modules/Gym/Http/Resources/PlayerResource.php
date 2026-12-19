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
            // The newest subscription, or null if the player never subscribed.
            'subscription' => $this->currentSubscription ? [
                'status' => $this->currentSubscription->status->value,
                'end_date' => $this->date($this->currentSubscription->end_date),
            ] : null,
        ];
    }
}
