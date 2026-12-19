<?php

namespace App\Modules\Gym\Http\Requests\Progress;

use App\Modules\Gym\Models\Measurement;
use App\Support\Http\Requests\ApiFormRequest;

/** POST /players/{id}/measurements — numbers like 82.5; at least one value is needed. */
class StoreMeasurementRequest extends ApiFormRequest
{
    public function rules(): array
    {
        $rules = [
            'date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];

        $others = Measurement::FIELDS;

        foreach (Measurement::FIELDS as $field) {
            $max = $field === 'body_fat' ? 100 : 999;
            $rules[$field] = [
                'nullable', 'numeric', 'min:0', "max:{$max}", 'decimal:0,2',
                'required_without_all:'.implode(',', array_diff($others, [$field])),
            ];
        }

        return $rules;
    }
}
