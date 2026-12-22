<?php

namespace Tests\Feature\Shop;

use App\Modules\Core\Models\User;
use App\Modules\Shop\Models\Order;
use App\Modules\Shop\Models\Variant;
use PHPUnit\Framework\Attributes\Test;

/**
 * F17 — shop dashboard, reports, verify and audit.
 *
 * The day (2026-12-20, gym time):
 *   INV-1  USD  2 × whey   @ 50     (cost 20)  → 1 returned later      net: 50 USD,  cost 20
 *   INV-2  SYP  3 × shaker @ 65000, rate 13000 (cost 1) — sold 01:30 Damascus = 22:30 UTC the day before
 *                                                                       net: 15 USD,  cost 3
 *   INV-3  USD  1 × whey, voided                                        left out
 * revenue 65.00 USD, cost 23.00, gross profit 42.00, margin 64.62 %.
 */
class ReportsTest extends ShopTestCase
{
    private Variant $whey;

    private Variant $shaker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-19 10:00:00');
        $this->whey = $this->variant(['sku' => 'WHEY']);
        $this->shaker = $this->variant(['sku' => 'SHAKER', 'price' => '65000', 'price_currency' => 'SYP'], product: 'Shaker');
        $this->stock($this->whey, 10, '20.00');
        $this->stock($this->shaker, 10, '1.00');

        // A sale on the 19th (gym time) that must not count on the 20th.
        $this->sell($this->whey, 1, '50', 'USD');

        $this->travelTo('2026-12-19 22:30:00'); // 01:30 on the 20th in Damascus
        $this->sell($this->shaker, 3, '65000', 'SYP');

        $this->travelTo('2026-12-20 09:00:00');
        $first = $this->sell($this->whey, 2, '50', 'USD');
        $this->shop('POST', "sales/{$first['id']}/returns", [
            'reason' => 'Wrong flavor', 'lines' => [['sale_line_id' => $first['lines'][0]['id'], 'qty' => 1, 'condition' => 'resaleable']],
        ])->assertCreated();
        $voided = $this->sell($this->whey, 1, '50', 'USD');
        $this->shop('POST', "sales/{$voided['id']}/void", ['reason' => 'Cashier mistake'])->assertOk();
    }

    private function sell(Variant $variant, int $qty, string $price, string $currency): array
    {
        return $this->shop('POST', 'sales', [
            'currency' => $currency, 'rate' => '13000', 'method' => 'cash',
            'lines' => [['variant_id' => $variant->id, 'qty' => $qty, 'unit_price' => $price]],
        ])->assertCreated()->json('data');
    }

    private function wheySupplierRow(): array
    {
        return collect($this->shop('GET', 'reports/suppliers')->assertOk()->json('data'))
            ->firstWhere('purchases_total.USD', '200.00');
    }

    #[Test]
    public function sales_are_counted_per_gym_day_net_of_returns_and_voids(): void
    {
        $report = $this->shop('GET', 'reports/sales?from=2026-12-20&to=2026-12-20')->assertOk()->json('data');

        $this->assertSame(['count' => 2, 'revenue' => ['SYP' => '195000.00', 'USD' => '50.00']], $report['summary']);
        $this->assertSame([['date' => '2026-12-20', 'count' => 2, 'total_usd' => '65.00']], $report['rows']);

        $this->shop('GET', 'reports/sales?from=2026-12-19&to=2026-12-20')
            ->assertJsonPath('data.summary.count', 3)
            ->assertJsonPath('data.rows.0', ['date' => '2026-12-19', 'count' => 1, 'total_usd' => '50.00']);
    }

    #[Test]
    public function profit_uses_the_cost_kept_on_each_line(): void
    {
        $this->assertSame([
            'revenue_usd' => '65.00',
            'cogs_usd' => '23.00',
            'gross_profit_usd' => '42.00',
            'pct_margin' => 64.62,
            'rows' => [['date' => '2026-12-20', 'revenue_usd' => '65.00', 'gross_profit_usd' => '42.00']],
        ], $this->shop('GET', 'reports/profit?from=2026-12-20&to=2026-12-20')->assertOk()->json('data'));

        $this->shop('GET', 'reports/profit?from=2027-01-01&to=2027-01-31')->assertJsonPath('data.pct_margin', 0);
    }

    #[Test]
    public function top_products_rank_by_quantity(): void
    {
        $this->assertSame([
            ['variant' => ['label' => 'Shaker — 2 kg / Chocolate', 'sku' => 'SHAKER'], 'qty' => 3, 'revenue_usd' => '15.00', 'profit_usd' => '12.00'],
            ['variant' => ['label' => 'Whey Protein — 2 kg / Chocolate', 'sku' => 'WHEY'], 'qty' => 1, 'revenue_usd' => '50.00', 'profit_usd' => '30.00'],
        ], $this->shop('GET', 'reports/top-products?from=2026-12-20&to=2026-12-20')->assertOk()->json('data'));

        $this->shop('GET', 'reports/top-products?from=2026-12-20&to=2026-12-20&limit=1')->assertJsonCount(1, 'data');
    }

    #[Test]
    public function stock_is_valued_at_average_cost(): void
    {
        // whey 10 − 1 − 2 + 1 returned − 1 + 1 voided = 8; shaker 7.
        $this->assertSame([
            'total_usd' => '167.00',
            'rows' => [
                ['variant' => ['label' => 'Whey Protein — 2 kg / Chocolate', 'sku' => 'WHEY'], 'qty_sellable' => 8, 'avg_cost_usd' => '20.00', 'value_usd' => '160.00'],
                ['variant' => ['label' => 'Shaker — 2 kg / Chocolate', 'sku' => 'SHAKER'], 'qty_sellable' => 7, 'avg_cost_usd' => '1.00', 'value_usd' => '7.00'],
            ],
        ], $this->shop('GET', 'reports/stock-valuation')->assertOk()->json('data'));
    }

    #[Test]
    public function the_suppliers_report_gives_totals_per_currency(): void
    {
        // stock() makes one supplier per call with a random name: pick the one that sold us the whey (200 USD).
        $supplierId = $this->wheySupplierRow()['supplier']['id'];
        $this->shop('POST', 'supplier-payments', ['supplier_id' => $supplierId, 'date' => '2026-12-20', 'pay_currency' => 'SYP', 'settle_currency' => 'USD', 'rate' => '13000', 'amount' => '1300000', 'method' => 'cash'])
            ->assertCreated();

        $row = $this->wheySupplierRow();

        $this->assertSame([
            'purchases_total' => ['SYP' => '0.00', 'USD' => '200.00'],
            'paid_total' => ['SYP' => '0.00', 'USD' => '100.00'], // 1,300,000 SYP settled 100 USD of debt
            'balance' => ['SYP' => '0.00', 'USD' => '100.00'],
        ], array_diff_key($row, ['supplier' => 1]));
        $this->assertSame(['id', 'name'], array_keys($row['supplier']));
    }

    #[Test]
    public function the_dashboard_kpis(): void
    {
        $this->variant(['sku' => 'EMPTY'], product: 'Gloves'); // active, no stock
        $this->shop('POST', 'purchases', [
            'supplier_id' => $this->supplier('Open PO')->id, 'date' => '2026-12-20', 'currency' => 'USD', 'rate' => '13000',
            'lines' => [['variant_id' => $this->whey->id, 'qty' => 5, 'unit_cost' => '20']],
        ])->assertCreated();
        Order::query()->create([
            'user_id' => User::factory()->customer()->create()->id, 'status' => 'pending', 'delivery_method' => 'pickup',
            'payment_method' => 'cod', 'currency' => 'USD', 'rate' => '13000', 'total' => '50.00',
        ]);

        $data = $this->shop('GET', 'dashboard')->assertOk()->json('data');

        $this->assertSame([
            'sales_today' => ['SYP' => '195000.00', 'USD' => '50.00'],
            'sales_month' => ['SYP' => '195000.00', 'USD' => '100.00'],
            'gross_profit_month' => '72.00', // 42 today + 30 on the 19th
            'stock_value_usd' => '167.00',
            'supplier_debt' => ['SYP' => '0.00', 'USD' => '210.00'],
            'pending_receipt_count' => 1,
            'out_of_stock_count' => 1,
            'new_orders_count' => 1,
        ], $data['kpis']);
        $this->assertCount(4, $data['recent_sales']);
        $this->assertSame('SHAKER', $data['top_products'][0]['variant']['sku']);
        $this->assertSame(['EMPTY'], array_column($data['out_of_stock'], 'sku'));
    }

    #[Test]
    public function verify_finds_balances_that_do_not_match_their_movements(): void
    {
        $this->shop('GET', 'verify')->assertOk()->assertExactJson(['data' => ['ok' => true, 'checked' => 2, 'mismatches' => []]]);

        $this->whey->refresh()->forceFill(['qty_sellable' => 99])->save(); // a change that bypassed the ledger

        $this->shop('GET', 'verify')->assertJsonPath('data.ok', false)->assertJsonPath('data.mismatches', [[
            'variant' => ['label' => 'Whey Protein — 2 kg / Chocolate', 'sku' => 'WHEY'], 'bucket' => 'sellable', 'balance' => 99, 'movements_sum' => 8,
        ]]);
    }

    #[Test]
    public function the_audit_trail_lists_sensitive_operations_newest_first(): void
    {
        $page = $this->shop('GET', 'audit?per_page=2')->assertOk();

        $page->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('data.0.action', 'shop.sale_voided')
            ->assertJsonPath('data.0.user', ['id' => $this->admin->id, 'name' => $this->admin->name]);
        $this->assertSame(['id', 'user', 'action', 'ref', 'detail', 'created_at'], array_keys($page->json('data.0')));
    }

    #[Test]
    public function reports_export_csv(): void
    {
        $csv = $this->shop('GET', 'reports/suppliers?format=csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
        $lines = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));

        $this->assertSame(['supplier', 'purchases_total', 'paid_total', 'balance'], $lines[0]);
        $this->assertContains('SYP 0.00 | USD 200.00', array_column($lines, 1));

        $profit = $this->shop('GET', 'reports/profit?from=2026-12-20&to=2026-12-20&format=csv')->getContent();
        $this->assertSame("\xEF\xBB\xBFdate,revenue_usd,gross_profit_usd\n2026-12-20,65.00,42.00\n", $profit);
    }

    #[Test]
    public function only_the_admin(): void
    {
        $coach = User::factory()->coach()->create();
        foreach (['dashboard', 'reports/sales', 'reports/profit', 'reports/top-products', 'reports/stock-valuation', 'reports/suppliers', 'verify', 'audit'] as $uri) {
            $this->assertApiError($this->actingWithToken($coach)->getJson(self::API.'/shop/'.$uri), 403, 'forbidden');
        }
    }
}
