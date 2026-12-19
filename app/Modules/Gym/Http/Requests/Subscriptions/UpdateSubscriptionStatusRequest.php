<?php

namespace App\Modules\Gym\Http\Requests\Subscriptions;

use App\Support\Http\Requests\ApiFormRequest;

/** PATCH /subscriptions/{id}/status — "expired" stops it now, "active" restores the computed status. */
class UpdateSubscriptionStatusRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', 'in:active,expired'],
        ];
    }
}
