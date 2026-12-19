<?php

namespace App\Modules\Gym\Http\Requests\Progress;

use App\Modules\Gym\Enums\PhotoType;
use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /players/{id}/photos — multipart/form-data, image up to 5 MB. */
class StorePhotoRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'date' => ['required', 'date_format:Y-m-d'],
            'type' => ['required', Rule::enum(PhotoType::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
