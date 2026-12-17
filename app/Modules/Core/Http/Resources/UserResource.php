<?php

namespace App\Modules\Core\Http\Resources;

use App\Modules\Core\Models\User;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin User */
class UserResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'role' => $this->role->value,
            'status' => $this->status->value,
            'permissions' => $this->permissions(),
        ];
    }
}
