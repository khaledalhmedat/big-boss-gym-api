<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Core\Enums\UserRole;
use App\Modules\Gym\Models\Subscription;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "subscription" object. price / paid / remaining are for admins only:
 * coaches never see amounts.
 *
 * @mixin Subscription
 */
class SubscriptionResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        $isAdmin = $request->user()?->hasRole(UserRole::Admin) ?? false;

        return [
            'id' => $this->id,
            'player' => ['id' => $this->member->id, 'name' => $this->member->name],
            'plan' => ['id' => $this->plan->id, 'name' => $this->plan->name, 'months' => $this->plan->months],
            'start_date' => $this->date($this->start_date),
            'end_date' => $this->date($this->end_date),
            'status' => $this->status->value,
            $this->mergeWhen($isAdmin, fn () => [
                'price' => $this->price,
                'paid' => $this->paid,
                'remaining' => $this->remaining(),
                'currency' => config('api.gym.currency'),
            ]),
        ];
    }
}
