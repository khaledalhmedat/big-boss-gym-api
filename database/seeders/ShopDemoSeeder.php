<?php

namespace Database\Seeders;

use App\Modules\Shop\Models\Category;
use App\Modules\Shop\Models\Product;
use App\Modules\Shop\Models\Supplier;
use App\Modules\Shop\Models\Variant;
use App\Modules\Shop\Services\PurchasingService;
use App\Modules\Shop\Services\SaleService;
use Illuminate\Database\Seeder;

/**
 * F15 demo data: categories, products with variants and barcodes, a supplier, a received
 * purchase (so stock and average cost come from real movements), a payment and a sale.
 * Runs once (skipped when products already exist).
 */
class ShopDemoSeeder extends Seeder
{
    public function run(PurchasingService $purchasing, SaleService $sales): void
    {
        if (Product::query()->exists()) {
            return;
        }

        $supplements = Category::query()->create(['name' => 'Supplements']);
        $gear = Category::query()->create(['name' => 'Gear']);

        $catalog = [
            [$supplements, 'Whey Protein', 'Fast-absorbing protein', [
                ['sku' => 'WHEY-2KG-CHOC', 'weight' => '2 kg', 'flavor' => 'Chocolate', 'price' => '55.00', 'price_currency' => 'USD', 'barcode' => '6291000000011'],
                ['sku' => 'WHEY-2KG-VAN', 'weight' => '2 kg', 'flavor' => 'Vanilla', 'price' => '55.00', 'price_currency' => 'USD', 'barcode' => '6291000000028'],
            ]],
            [$supplements, 'Creatine', 'Monohydrate', [
                ['sku' => 'CREA-300G', 'weight' => '300 g', 'price' => '25.00', 'price_currency' => 'USD', 'barcode' => '6291000000035'],
            ]],
            [$gear, 'Shaker', 'Leak-proof shaker', [
                ['sku' => 'SHAKER-700-BLK', 'size' => '700 ml', 'color' => 'Black', 'price' => '75000.00', 'price_currency' => 'SYP', 'barcode' => '6291000000042'],
            ]],
        ];

        $variants = [];
        foreach ($catalog as [$category, $name, $description, $items]) {
            $product = Product::query()->create(['category_id' => $category->id, 'name' => $name, 'description' => $description]);

            foreach ($items as $item) {
                $barcode = $item['barcode'];
                unset($item['barcode']);
                $variant = Variant::query()->create($item + ['product_id' => $product->id]);
                $variant->barcodes()->create(['code' => $barcode]);
                $variants[$variant->sku] = $variant;
            }
        }

        $supplier = Supplier::query()->create(['name' => 'Nutri Supply Co', 'phone' => '0991112233']);

        $purchase = $purchasing->createPurchase([
            'supplier_id' => $supplier->id, 'date' => now()->subDays(10)->toDateString(), 'currency' => 'USD', 'rate' => '13000',
            'lines' => [
                ['variant_id' => $variants['WHEY-2KG-CHOC']->id, 'qty' => 12, 'unit_cost' => '38.00'],
                ['variant_id' => $variants['WHEY-2KG-VAN']->id, 'qty' => 2, 'unit_cost' => '38.00'],
                ['variant_id' => $variants['CREA-300G']->id, 'qty' => 20, 'unit_cost' => '14.00'],
                ['variant_id' => $variants['SHAKER-700-BLK']->id, 'qty' => 30, 'unit_cost' => '3.00'],
            ],
        ]);
        $purchasing->receive($purchase, [
            'date' => now()->subDays(9)->toDateString(),
            'lines' => $purchase->lines->map(fn ($line) => ['purchase_line_id' => $line->id, 'qty' => $line->qty])->all(),
        ]);
        $purchasing->pay([
            'supplier_id' => $supplier->id, 'date' => now()->subDays(5)->toDateString(), 'pay_currency' => 'USD', 'amount' => '500',
            'settle_currency' => 'USD', 'method' => 'transfer',
        ]);

        $sales->create([
            'currency' => 'USD', 'method' => 'cash', 'note' => 'Demo sale',
            'lines' => [
                ['variant_id' => $variants['WHEY-2KG-CHOC']->id, 'qty' => 2, 'unit_price' => '55.00'],
                ['variant_id' => $variants['CREA-300G']->id, 'qty' => 1, 'unit_price' => '25.00'],
            ],
        ]);
    }
}
