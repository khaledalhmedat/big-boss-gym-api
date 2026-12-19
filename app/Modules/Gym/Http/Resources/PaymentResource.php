<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\Payment;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The spec's "payment" object. total = subscription price, paid = this payment,
 * remaining = what was left after it.
 *
 * @mixin Payment
 */
class PaymentResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'no' => $this->no,
            'subscription_id' => $this->subscription_id,
            'player' => ['id' => $this->member->id, 'name' => $this->member->name],
            'service' => $this->service,
            'total' => $this->total,
            'paid' => $this->amount,
            'remaining' => $this->remaining,
            'currency' => config('api.gym.currency'),
            'method' => $this->method->value,
            'paid_on' => $this->date($this->paid_on),
            'processed_by' => $this->processedBy ? ['id' => $this->processedBy->id, 'name' => $this->processedBy->name] : null,
            'status' => $this->status,
        ];
    }
}
