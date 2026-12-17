<?php

namespace App\Modules\Core\Http\Resources;

use App\Modules\Core\DTOs\AuthResult;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @property AuthResult $resource */
class AuthTokenResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'token' => $this->resource->token,
            'token_type' => 'Bearer',
            'user' => new UserResource($this->resource->user),
        ];
    }
}
