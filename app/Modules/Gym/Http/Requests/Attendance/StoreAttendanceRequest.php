<?php

namespace App\Modules\Gym\Http\Requests\Attendance;

use App\Support\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** POST /attendance */
class StoreAttendanceRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'player_id' => ['required', 'integer', Rule::exists('members', 'id')],
        ];
    }
}
