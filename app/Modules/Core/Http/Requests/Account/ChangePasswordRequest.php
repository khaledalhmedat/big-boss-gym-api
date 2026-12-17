<?php

namespace App\Modules\Core\Http\Requests\Account;

use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:255'],
            'new_password' => ['required', 'string', 'max:255', 'different:current_password', Password::defaults()],
        ];
    }
}
