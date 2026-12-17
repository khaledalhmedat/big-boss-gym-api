<?php

namespace App\Modules\Core\Http\Requests\Auth;

use App\Modules\Core\DTOs\RegisterData;
use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Http\Requests\Concerns\NormalizesPhone;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends ApiFormRequest
{
    use NormalizesPhone;

    public function rules(): array
    {
        // Phone uniqueness is a business rule (phone_taken), enforced in AuthService.
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => $this->phoneRules(),
            'password' => ['required', 'string', 'max:255', Password::defaults()],
            'device_name' => ['sometimes', 'string', 'max:255'],
        ];
    }

    public function toDto(): RegisterData
    {
        return new RegisterData(
            name: $this->string('name')->squish()->toString(),
            phone: $this->string('phone')->toString(),
            password: $this->string('password')->toString(),
            deviceName: $this->string('device_name', 'mobile')->trim()->toString(),
        );
    }
}
