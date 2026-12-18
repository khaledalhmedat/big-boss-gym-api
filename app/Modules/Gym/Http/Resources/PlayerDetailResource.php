<?php

namespace App\Modules\Gym\Http\Resources;

use Illuminate\Http\Request;

/** GET /players/{id}: the player plus a count for each tab of the player screen. */
class PlayerDetailResource extends PlayerResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            // Each later feature adds its tab here (subscriptions, attendance, measurements, ...).
            'counts' => (object) [],
        ];
    }
}
