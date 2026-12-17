<?php

namespace App\Modules\Core\Http\Requests\Auth;

use App\Modules\Core\DTOs\LoginData;
use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Http\Requests\Concerns\NormalizesPhone;

class LoginRequest extends ApiFormRequest
{
    use NormalizesPhone;

    public function rules(): array
    {
        return [
            // No format rule on login: a malformed phone simply fails as invalid credentials.
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:255'],
        ];
    }

    public function toDto(): LoginData
    {
        return new LoginData(
            phone: $this->string('phone')->toString(),
            password: $this->string('password')->toString(),
            deviceName: $this->string('device_name')->trim()->toString(),
        );
    }
}
