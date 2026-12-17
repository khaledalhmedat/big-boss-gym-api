<?php

namespace App\Modules\Core\Http\Requests\Auth;

use App\Modules\Core\DTOs\ActivateAccountData;
use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Http\Requests\Concerns\NormalizesPhone;
use Illuminate\Validation\Rules\Password;

class ActivateAccountRequest extends ApiFormRequest
{
    use NormalizesPhone {
        prepareForValidation as normalizePhone;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizePhone();

        // Users may type the code in lower case or with a separator ("abcd-efgh").
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(preg_replace('/[\s\-]/', '', $this->input('code')))]);
        }
    }

    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'size:'.config('api.activation.length')],
            'password' => ['required', 'string', 'max:255', Password::defaults()],
            'device_name' => ['sometimes', 'string', 'max:255'],
        ];
    }

    public function toDto(): ActivateAccountData
    {
        return new ActivateAccountData(
            phone: $this->string('phone')->toString(),
            code: $this->string('code')->toString(),
            password: $this->string('password')->toString(),
            deviceName: $this->string('device_name', 'mobile')->trim()->toString(),
        );
    }
}
