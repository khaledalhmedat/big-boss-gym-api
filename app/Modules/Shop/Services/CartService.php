<?php

namespace App\Modules\Shop\Services;

use App\Modules\Shop\Models\ShopSetting;
use App\Modules\Shop\Models\Variant;
use App\Modules\Shop\Repositories\CatalogRepository;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * F14 — prices a cart in the currency the customer chose.
 *
 * unit_price = the variant price converted with the shop's default rate (SYP per 1 USD),
 * rounded to 2 decimals. A line is ok when the item is on sale and 1 ≤ qty ≤ available_qty;
 * total adds the ok lines only.
 */
class CartService
{
    public function __construct(private readonly CatalogRepository $catalog) {}

    /**
     * @param  list<array{variant_id: int, qty: int}>  $items
     * @return array{lines: list<array<string, mixed>>, total: string, currency: string}
     */
    public function validate(array $items, string $currency): array
    {
        $rate = ShopSetting::current()->default_rate;
        $variants = $this->variants($items);
        $total = '0.00';
        $lines = [];

        foreach ($items as $item) {
            $variant = $variants[(int) $item['variant_id']];
            $qty = (int) $item['qty'];
            $onSale = self::onSale($variant);
            $available = $onSale ? $variant->available() : 0;
            $unitPrice = self::unitPrice($variant, $currency, $rate);
            $ok = $onSale && $qty >= 1 && $qty <= $available;

            if ($ok) {
                $total = bcadd($total, Money::mul((string) $qty, $unitPrice), 2);
            }

            $lines[] = [
                'variant' => ['id' => $variant->id, 'label' => $variant->label(), 'sku' => $variant->sku],
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'available_qty' => $available,
                'ok' => $ok,
            ];
        }

        return ['lines' => $lines, 'total' => $total, 'currency' => $currency];
    }

    /** @return Collection<int, Variant> */
    public function variants(array $items): Collection
    {
        return $this->catalog->variantsForStore(collect($items)->pluck('variant_id')->map(fn ($id) => (int) $id)->all());
    }

    /** The variant, its product and its category are all active. */
    public static function onSale(Variant $variant): bool
    {
        return $variant->active && $variant->product->active && (bool) $variant->product->category?->active;
    }

    public static function unitPrice(Variant $variant, string $currency, string $rate): string
    {
        return Money::convert($variant->price, $variant->price_currency->value, $currency, $rate);
    }
}
