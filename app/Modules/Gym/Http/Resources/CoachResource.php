<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Core\Models\User;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "coach" object. players[] is included only on GET /coaches/{id}.
 *
 * @mixin User
 */
class CoachResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'specialty' => $this->coachProfile?->specialty,
            'bio' => $this->coachProfile?->bio,
            'status' => $this->status->value,
            'players_count' => (int) $this->coached_players_count,
            'players' => CoachPlayerResource::collection($this->whenLoaded('coachedPlayers')),
        ];
    }
}
