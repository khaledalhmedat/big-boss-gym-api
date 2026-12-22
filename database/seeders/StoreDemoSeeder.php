<?php

namespace Database\Seeders;

use App\Modules\Core\Models\User;
use App\Modules\Shop\Models\Order;
use App\Modules\Shop\Models\Variant;
use App\Modules\Shop\Services\AddressService;
use App\Modules\Shop\Services\OrderService;
use Illuminate\Database\Seeder;

/**
 * F14/F16 demo data for the demo customer (0933333333): an address, a pending pickup order
 * and a confirmed delivery order (its stock is reserved). Goes through the services, so the
 * reservation is a real movement. Runs once (skipped when orders already exist).
 */
class StoreDemoSeeder extends Seeder
{
    public function run(AddressService $addresses, OrderService $orders): void
    {
        $customer = User::query()->where('phone', '0933333333')->first();
        $whey = Variant::query()->where('sku', 'WHEY-2KG-CHOC')->first();
        $shaker = Variant::query()->where('sku', 'SHAKER-700-BLK')->first();

        if (! $customer || ! $whey || ! $shaker || Order::query()->exists()) {
            return;
        }

        $home = $addresses->create($customer, [
            'label' => 'Home', 'city' => 'Damascus', 'address_line' => 'Mazzeh, Street 12, Building 4', 'phone' => $customer->phone,
        ]);

        $orders->place($customer, [
            'items' => [['variant_id' => $shaker->id, 'qty' => 1]],
            'currency' => 'SYP', 'delivery_method' => 'pickup', 'payment_method' => 'cod', 'note' => 'I will pick it up after training',
        ]);

        $delivery = $orders->place($customer, [
            'items' => [['variant_id' => $whey->id, 'qty' => 1], ['variant_id' => $shaker->id, 'qty' => 1]],
            'currency' => 'USD', 'delivery_method' => 'delivery', 'address_id' => $home->id, 'payment_method' => 'cod',
        ]);
        $orders->confirm($delivery->id);
    }
}
