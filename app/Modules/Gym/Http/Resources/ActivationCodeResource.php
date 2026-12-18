<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Core\DTOs\IssuedActivationCode;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The plain activation code. It is returned once and never stored in plain text.
 *
 * @mixin IssuedActivationCode
 */
class ActivationCodeResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            'expires_at' => $this->datetime($this->expiresAt),
        ];
    }
}
