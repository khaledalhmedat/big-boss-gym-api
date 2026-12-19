<?php

namespace App\Modules\Gym\Http\Requests\Training;

use App\Support\Http\Requests\ApiFormRequest;

/** PATCH /member-training-programs/{id}: end_date and/or active */
class UpdateAssignmentRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
