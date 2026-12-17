<?php

namespace App\Modules\Core\Http\Requests\Account;

use App\Modules\Core\Enums\DevicePlatform;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

class StoreDeviceTokenRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:512', 'not_regex:/[\/\s]/'],
            'platform' => ['required', 'string', Rule::enum(DevicePlatform::class)],
        ];
    }

    public function platform(): DevicePlatform
    {
        return $this->enum('platform', DevicePlatform::class);
    }
}
