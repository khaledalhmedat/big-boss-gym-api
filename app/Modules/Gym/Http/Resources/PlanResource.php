<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Plan;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin Plan */
class PlanResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'months' => $this->months,
            'price' => $this->price,
            'currency' => config('api.gym.currency'),
            'active' => $this->active,
        ];
    }
}
