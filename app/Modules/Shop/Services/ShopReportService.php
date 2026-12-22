<?php

namespace App\Modules\Shop\Services;

use App\Modules\Shop\Http\Resources\SaleResource;
use App\Modules\Shop\Http\Resources\VariantShortResource;
use App\Modules\Shop\Models\Variant;
use App\Modules\Shop\Repositories\ShopReportRepository;
use App\Support\Http\Export\Csv;
use App\Support\Money;
use App\Support\Time\GymClock;
use Illuminate\Support\Collection;

/**
 * F17 — shop dashboard and reports.
 *
 * Sales figures count completed sales (voided ones are left out) net of returns:
 * each line counts qty − returned_qty. A sale's USD value uses that sale's own rate
 * (SYP per 1 USD); cost is the average cost kept on the line when it was sold.
 * Days are gym days (api.gym.timezone); amounts are rounded half-up to 2 decimals at the end.
 */
class ShopReportService
{
    private const SCALE = 6;

    public function __construct(private readonly ShopReportRepository $reports) {}

    // ---- Dashboard --------------------------------------------------------------

    public function dashboard(): array
    {
        $today = GymClock::today();
        $monthStart = GymClock::now()->startOfMonth()->toDateString();

        $todayLines = $this->lines($today, $today);
        $monthLines = $this->lines($monthStart, $today);
        $month = $this->totals($monthLines);

        $debt = ['SYP' => '0.00', 'USD' => '0.00'];
        foreach ($this->supplierRows() as $row) {
            foreach ($row['balance'] as $currency => $amount) {
                $debt[$currency] = bcadd($debt[$currency], $amount, 2);
            }
        }

        return [
            'kpis' => [
                'sales_today' => $this->totals($todayLines)['by_currency'],
                'sales_month' => $month['by_currency'],
                'gross_profit_month' => Money::round(bcsub($month['revenue_usd'], $month['cogs_usd'], self::SCALE)),
                'stock_value_usd' => $this->stockValuation()['total_usd'],
                'supplier_debt' => $debt,
                'pending_receipt_count' => $this->reports->pendingReceiptCount(),
                'out_of_stock_count' => $this->reports->outOfStockCount(),
                'new_orders_count' => $this->reports->newOrdersCount(),
            ],
            'recent_sales' => SaleResource::collection($this->reports->recentSales(5))->resolve(),
            'top_products' => $this->topProductsFrom($monthLines, 5),
            'out_of_stock' => VariantShortResource::collection($this->reports->outOfStock(20))->resolve(),
        ];
    }

    // ---- Reports ----------------------------------------------------------------

    /** One row per day with sales. */
    public function sales(string $from, string $to): array
    {
        $lines = $this->lines($from, $to);
        $totals = $this->totals($lines);

        $rows = $lines->groupBy(fn ($line) => GymClock::dateOf($line->sold_at))->map(fn (Collection $day, string $date) => [
            'date' => $date,
            'count' => $day->pluck('sale_id')->unique()->count(),
            'total_usd' => Money::round($this->totals($day)['revenue_usd']),
        ]);

        return [
            'summary' => ['count' => $lines->pluck('sale_id')->unique()->count(), 'revenue' => $totals['by_currency']],
            'rows' => $rows->values()->take(Csv::MAX_ROWS)->all(),
        ];
    }

    /** pct_margin = gross profit ÷ revenue × 100 (0 when there is no revenue). */
    public function profit(string $from, string $to): array
    {
        $lines = $this->lines($from, $to);
        $totals = $this->totals($lines);
        $profit = bcsub($totals['revenue_usd'], $totals['cogs_usd'], self::SCALE);

        $rows = $lines->groupBy(fn ($line) => GymClock::dateOf($line->sold_at))->map(function (Collection $day, string $date) {
            $t = $this->totals($day);

            return [
                'date' => $date,
                'revenue_usd' => Money::round($t['revenue_usd']),
                'gross_profit_usd' => Money::round(bcsub($t['revenue_usd'], $t['cogs_usd'], self::SCALE)),
            ];
        });

        return [
            'revenue_usd' => Money::round($totals['revenue_usd']),
            'cogs_usd' => Money::round($totals['cogs_usd']),
            'gross_profit_usd' => Money::round($profit),
            'pct_margin' => bccomp($totals['revenue_usd'], '0', self::SCALE) === 0
                ? 0
                : round((float) bcdiv(bcmul($profit, '100', self::SCALE), $totals['revenue_usd'], self::SCALE), 2),
            'rows' => $rows->values()->take(Csv::MAX_ROWS)->all(),
        ];
    }

    public function topProducts(string $from, string $to, int $limit): array
    {
        return $this->topProductsFrom($this->lines($from, $to), $limit);
    }

    /** Sellable stock at its average cost. */
    public function stockValuation(): array
    {
        $rows = $this->reports->stockOnHand()->map(fn (Variant $v) => [
            'variant' => ['label' => $v->label(), 'sku' => $v->sku],
            'qty_sellable' => $v->qty_sellable,
            'avg_cost_usd' => Money::round($v->avg_cost_usd),
            'value_usd' => Money::mul((string) $v->qty_sellable, $v->avg_cost_usd),
        ]);

        return [
            'total_usd' => $rows->reduce(fn (string $sum, array $row) => bcadd($sum, $row['value_usd'], 2), '0.00'),
            'rows' => $rows->values()->take(Csv::MAX_ROWS)->all(),
        ];
    }

    /**
     * Per supplier and currency: purchases_total = goods received, paid_total = payments made,
     * balance = what we owe (opening + received − paid).
     */
    public function supplierRows(): array
    {
        $zero = ['SYP' => '0.00', 'USD' => '0.00'];
        $sums = $this->reports->supplierLedgerSums()->groupBy('supplier_id');

        return $this->reports->suppliers()->map(function ($supplier) use ($sums, $zero) {
            $row = ['supplier' => ['id' => $supplier->id, 'name' => $supplier->name], 'purchases_total' => $zero, 'paid_total' => $zero, 'balance' => $zero];

            foreach ($sums->get($supplier->id, collect()) as $sum) {
                $currency = $sum->currency;
                if ($sum->doc_type === 'receipt') {
                    $row['purchases_total'][$currency] = bcadd($row['purchases_total'][$currency], (string) $sum->debit, 2);
                }
                if ($sum->doc_type === 'payment') {
                    $row['paid_total'][$currency] = bcadd($row['paid_total'][$currency], (string) $sum->credit, 2);
                }
                $row['balance'][$currency] = bcadd($row['balance'][$currency], bcsub((string) $sum->debit, (string) $sum->credit, 2), 2);
            }

            return $row;
        })->values()->all();
    }

    /** Compares every stored balance (per bucket) with the sum of its movements. */
    public function verify(): array
    {
        $sums = $this->reports->movementSums()->groupBy('variant_id');
        $variants = $this->reports->allVariants();
        $mismatches = [];

        foreach ($variants as $variant) {
            $byBucket = $sums->get($variant->id, collect())->pluck('total', 'bucket');

            foreach (['sellable', 'defective', 'reserved'] as $bucket) {
                $balance = $variant->{'qty_'.$bucket};
                $movements = (int) ($byBucket[$bucket] ?? 0);

                if ($balance !== $movements) {
                    $mismatches[] = [
                        'variant' => ['label' => $variant->label(), 'sku' => $variant->sku],
                        'bucket' => $bucket,
                        'balance' => $balance,
                        'movements_sum' => $movements,
                    ];
                }
            }
        }

        return ['ok' => $mismatches === [], 'checked' => $variants->count(), 'mismatches' => $mismatches];
    }

    // ---- Internals --------------------------------------------------------------

    /** Sale lines sold between two gym dates (inclusive). */
    private function lines(string $from, string $to): Collection
    {
        return $this->reports->saleLines(GymClock::startOfDayUtc($from), GymClock::startOfDayUtc($to)->addDay());
    }

    /** @return array{by_currency: array{SYP: string, USD: string}, revenue_usd: string, cogs_usd: string} */
    private function totals(Collection $lines): array
    {
        $byCurrency = ['SYP' => '0', 'USD' => '0'];
        $revenueUsd = '0';
        $cogsUsd = '0';

        foreach ($lines as $line) {
            [$amount, $usd, $cogs] = $this->figures($line);
            $byCurrency[$line->currency] = bcadd($byCurrency[$line->currency], $amount, self::SCALE);
            $revenueUsd = bcadd($revenueUsd, $usd, self::SCALE);
            $cogsUsd = bcadd($cogsUsd, $cogs, self::SCALE);
        }

        return [
            'by_currency' => array_map(fn (string $v) => Money::round($v), $byCurrency),
            'revenue_usd' => $revenueUsd,
            'cogs_usd' => $cogsUsd,
        ];
    }

    /** @return array{0: string, 1: string, 2: string} amount in the sale currency, the same in USD, cost in USD */
    private function figures(object $line): array
    {
        $net = (string) ($line->qty - $line->returned_qty);
        $amount = bcmul($net, (string) $line->unit_price, self::SCALE);
        $usd = $line->currency === 'USD' ? $amount : bcdiv($amount, (string) $line->rate, self::SCALE);

        return [$amount, $usd, bcmul($net, (string) $line->unit_cost_usd, self::SCALE)];
    }

    private function topProductsFrom(Collection $lines, int $limit): array
    {
        $groups = $lines->groupBy('variant_id')
            ->map(function (Collection $group, int $variantId) {
                $t = $this->totals($group);

                return [
                    'variant_id' => $variantId,
                    'qty' => (int) $group->sum(fn ($l) => $l->qty - $l->returned_qty),
                    'revenue_usd' => Money::round($t['revenue_usd']),
                    'profit_usd' => Money::round(bcsub($t['revenue_usd'], $t['cogs_usd'], self::SCALE)),
                ];
            })
            ->filter(fn (array $row) => $row['qty'] > 0)
            ->sortBy([['qty', 'desc'], [fn ($a, $b) => bccomp($b['revenue_usd'], $a['revenue_usd'], 2)]])
            ->take($limit);

        $variants = $this->reports->variantsById($groups->pluck('variant_id')->all());

        return $groups->map(fn (array $row) => [
            'variant' => ['label' => $variants[$row['variant_id']]->label(), 'sku' => $variants[$row['variant_id']]->sku],
            'qty' => $row['qty'],
            'revenue_usd' => $row['revenue_usd'],
            'profit_usd' => $row['profit_usd'],
        ])->values()->all();
    }
}
