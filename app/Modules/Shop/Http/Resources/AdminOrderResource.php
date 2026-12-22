<?php

namespace App\Modules\Shop\Http\Resources;

use Illuminate\Http\Request;

/** The order as the admin sees it: plus the customer, the cancel reason and the sale made on delivery. */
class AdminOrderResource extends OrderResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'customer' => ['id' => $this->user->id, 'name' => $this->user->name, 'phone' => $this->user->phone],
            'cancel_reason' => $this->cancel_reason,
            'sale_id' => $this->sale_id,
        ];
    }
}
