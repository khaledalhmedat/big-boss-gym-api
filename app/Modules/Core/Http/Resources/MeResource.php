<?php

namespace App\Modules\Core\Http\Resources;

use App\Modules\Core\Contracts\PlayerIdResolver;
use App\Modules\Core\Enums\UserRole;
use App\Modules\Core\Models\User;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin User */
class MeResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'user' => new UserResource($this->resource),
            'player_id' => $this->role === UserRole::Player
                ? app(PlayerIdResolver::class)->forUser($this->resource)
                : null,
        ];
    }
}
