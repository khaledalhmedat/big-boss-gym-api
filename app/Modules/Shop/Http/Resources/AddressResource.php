<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\Address;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin Address */
class AddressResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'city' => $this->city,
            'address_line' => $this->address_line,
            'phone' => $this->phone,
            'is_default' => $this->is_default,
        ];
    }
}
