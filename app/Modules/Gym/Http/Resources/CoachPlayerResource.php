<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Member;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * A player as shown inside a coach's details.
 *
 * @mixin Member
 */
class CoachPlayerResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'join_date' => $this->date($this->join_date),
            'status' => $this->status->value,
            'account_status' => $this->account_status->value,
        ];
    }
}
