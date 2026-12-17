<?php

namespace App\Modules\Core\Http\Requests\Account;

use App\Modules\Core\DTOs\UpdateProfileData;
use App\Support\Http\Requests\ApiFormRequest;
use App\Support\Http\Requests\Concerns\NormalizesPhone;

class UpdateProfileRequest extends ApiFormRequest
{
    use NormalizesPhone;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => $this->phoneRules(),
        ];
    }

    public function toDto(): UpdateProfileData
    {
        return new UpdateProfileData(
            name: $this->string('name')->squish()->toString(),
            phone: $this->string('phone')->toString(),
        );
    }
}
