<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\Supplier;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * balance per currency: positive = we owe the supplier. Pass the balances in with additional().
 *
 * @mixin Supplier
 */
class SupplierResource extends ApiResource
{
    /** @var array<int, array{SYP: string, USD: string}> */
    public static array $balances = [];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'note' => $this->note,
            'active' => $this->active,
            'balance' => self::$balances[$this->id] ?? ['SYP' => '0.00', 'USD' => '0.00'],
        ];
    }
}
