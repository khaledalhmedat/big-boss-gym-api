<?php

namespace Tests\Feature\Shop;

use App\Modules\Shop\Models\StockMovement;
use App\Modules\Shop\Models\Variant;
use PHPUnit\Framework\Attributes\Test;

/** F15 §17.3 — suppliers, purchases, receiving, supplier payments and statements. */
class PurchasingTest extends ShopTestCase
{
    private function purchase(Variant $variant, int $qty = 10, string $unitCost = '20.00', string $currency = 'USD', array $extra = []): array
    {
        return $this->shop('POST', 'purchases', $extra + [
            'supplier_id' => $this->supplier()->id,
            'date' => '2026-12-01',
            'currency' => $currency,
            'rate' => '13000',
            'supplier_ref' => 'INV-77',
            'lines' => [['variant_id' => $variant->id, 'qty' => $qty, 'unit_cost' => $unitCost]],
        ])->assertCreated()->json('data');
    }

    #[Test]
    public function suppliers_have_a_balance_per_currency(): void
    {
        $id = $this->shop('POST', 'suppliers', ['name' => 'Nutri Co', 'phone' => '0991234567'])
            ->assertCreated()
            ->assertJsonPath('data.balance', ['SYP' => '0.00', 'USD' => '0.00'])
            ->json('data.id');

        $this->shop('POST', "suppliers/{$id}/opening", ['currency' => 'USD', 'amount' => '500', 'date' => '2026-11-01'])
            ->assertCreated()->assertJsonPath('data.amount', '500.00');
        $this->shop('POST', "suppliers/{$id}/opening", ['currency' => 'SYP', 'amount' => '-100000', 'date' => '2026-11-01'])
            ->assertCreated()->assertJsonPath('data.amount', '-100000.00');
        $this->assertApiError($this->shop('POST', "suppliers/{$id}/opening", ['currency' => 'USD', 'amount' => '1', 'date' => '2026-11-01']), 409, 'conflict');

        $this->shop('GET', 'suppliers?q=nutri')->assertJsonPath('data.0.balance', ['SYP' => '-100000.00', 'USD' => '500.00']);
        $this->shop('PUT', "suppliers/{$id}", ['name' => 'Nutri Co Ltd', 'active' => false])->assertOk()->assertJsonPath('data.active', false);
    }

    #[Test]
    public function receiving_adds_stock_moves_the_average_cost_and_raises_the_debt(): void
    {
        $variant = $this->variant();
        $po = $this->purchase($variant, 10, '20.00');

        $this->assertSame('open', $po['status']);
        $this->assertSame('200.00', $po['total']);
        $this->assertSame('13000.00', $po['rate']);

        $receipt = $this->shop('POST', "purchases/{$po['id']}/receive", ['date' => '2026-12-02', 'lines' => [['purchase_line_id' => $po['lines'][0]['id'], 'qty' => 4]]])
            ->assertCreated()
            ->assertJsonPath('data.purchase_no', $po['no'])
            ->assertJsonPath('data.lines.0.qty', 4)
            ->json('data');

        $this->shop('GET', "purchases/{$po['id']}")
            ->assertJsonPath('data.status', 'partial')
            ->assertJsonPath('data.lines.0.received_qty', 4)
            ->assertJsonPath('data.receipts.0.no', $receipt['no']);

        $this->assertSame(4, $variant->refresh()->qty_sellable);
        $this->assertSame('20.0000', $variant->avg_cost_usd);
        $this->shop('GET', 'suppliers')->assertJsonPath('data.0.balance.USD', '80.00');

        // A second purchase in SYP at 26000 SYP (= 2 USD at 13000) moves the average: (4×20 + 6×2) / 10 = 9.2
        $syp = $this->purchase($variant, 6, '26000', 'SYP');
        $this->shop('POST', "purchases/{$syp['id']}/receive", ['date' => '2026-12-03', 'lines' => [['purchase_line_id' => $syp['lines'][0]['id'], 'qty' => 6]]])->assertCreated();
        $this->assertSame('9.2000', $variant->refresh()->avg_cost_usd);
        $this->assertSame('received', $this->shop('GET', "purchases/{$syp['id']}")->json('data.status'));
    }

    #[Test]
    public function receiving_more_than_ordered_is_refused(): void
    {
        $variant = $this->variant();
        $po = $this->purchase($variant, 5);
        $line = $po['lines'][0]['id'];

        $this->shop('POST', "purchases/{$po['id']}/receive", ['date' => '2026-12-02', 'lines' => [['purchase_line_id' => $line, 'qty' => 3]]])->assertCreated();
        $this->assertApiError(
            $this->shop('POST', "purchases/{$po['id']}/receive", ['date' => '2026-12-02', 'lines' => [['purchase_line_id' => $line, 'qty' => 3]]]),
            422,
            'over_receipt',
        )->assertJsonValidationErrors(['lines.0.qty']);

        $this->assertSame(3, $variant->refresh()->qty_sellable);
    }

    #[Test]
    public function the_same_idempotency_key_never_receives_twice(): void
    {
        $variant = $this->variant();
        $po = $this->purchase($variant, 5);
        $body = ['date' => '2026-12-02', 'lines' => [['purchase_line_id' => $po['lines'][0]['id'], 'qty' => 2]]];

        $first = $this->shop('POST', "purchases/{$po['id']}/receive", $body, 'receive-key')->assertCreated();
        $again = $this->shop('POST', "purchases/{$po['id']}/receive", $body, 'receive-key')->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.no'), $again->json('data.no'));
        $this->assertSame(2, $variant->refresh()->qty_sellable);
        $this->assertSame(1, StockMovement::query()->count());

        $this->assertApiError($this->flushHeaders()->actingWithToken($this->admin)->postJson(self::API."/shop/purchases/{$po['id']}/receive", $body), 422, 'idempotency_key_required');
    }

    #[Test]
    public function only_an_untouched_purchase_can_be_cancelled(): void
    {
        $variant = $this->variant();
        $open = $this->purchase($variant);
        $received = $this->purchase($variant);
        $this->shop('POST', "purchases/{$received['id']}/receive", ['date' => '2026-12-02', 'lines' => [['purchase_line_id' => $received['lines'][0]['id'], 'qty' => 1]]]);

        $this->assertApiError($this->shop('POST', "purchases/{$open['id']}/cancel", ['reason' => 'x']), 422, 'reason_required');
        $this->shop('POST', "purchases/{$open['id']}/cancel", ['reason' => 'Supplier out of stock'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertApiError($this->shop('POST', "purchases/{$received['id']}/cancel", ['reason' => 'Changed mind']), 409, 'conflict');

        $this->assertApiError(
            $this->shop('POST', "purchases/{$open['id']}/receive", ['date' => '2026-12-02', 'lines' => [['purchase_line_id' => $open['lines'][0]['id'], 'qty' => 1]]]),
            409,
            'conflict',
        );
        $this->shop('GET', 'purchases?status=cancelled')->assertJsonPath('meta.total', 1);
    }

    #[Test]
    public function payments_settle_the_debt_in_one_currency(): void
    {
        $supplier = $this->supplier();
        $this->shop('POST', "suppliers/{$supplier->id}/opening", ['currency' => 'USD', 'amount' => '100', 'date' => '2026-11-01']);

        // Paying 650,000 SYP settles 50 USD at 13000.
        $this->shop('POST', 'supplier-payments', [
            'supplier_id' => $supplier->id, 'date' => '2026-12-05', 'pay_currency' => 'SYP', 'amount' => '650000',
            'settle_currency' => 'USD', 'rate' => '13000', 'method' => 'cash',
        ])->assertCreated()
            ->assertJsonPath('data.settled', '50.00')
            ->assertJsonPath('data.amount', '650000.00')
            ->assertJsonPath('data.balance', ['SYP' => '0.00', 'USD' => '50.00']);

        $this->assertApiError($this->shop('POST', 'supplier-payments', [
            'supplier_id' => $supplier->id, 'date' => '2026-12-05', 'pay_currency' => 'USD', 'amount' => '50.01',
            'settle_currency' => 'USD', 'method' => 'cash',
        ]), 422, 'over_payment');

        $this->shop('GET', "supplier-payments?supplier_id={$supplier->id}")->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.method', 'cash');
    }

    #[Test]
    public function the_statement_has_running_balances_per_currency(): void
    {
        $supplier = $this->supplier();
        $variant = $this->variant();
        $this->shop('POST', "suppliers/{$supplier->id}/opening", ['currency' => 'USD', 'amount' => '100', 'date' => '2026-11-01']);
        $po = $this->purchase($variant, 2, '30', 'USD', ['supplier_id' => $supplier->id]);
        $this->shop('POST', "purchases/{$po['id']}/receive", ['date' => '2026-12-02', 'lines' => [['purchase_line_id' => $po['lines'][0]['id'], 'qty' => 2]]]);
        $this->shop('POST', 'supplier-payments', ['supplier_id' => $supplier->id, 'date' => '2026-12-10', 'pay_currency' => 'USD', 'amount' => '40', 'settle_currency' => 'USD', 'method' => 'transfer']);

        $this->shop('GET', "suppliers/{$supplier->id}/statement")
            ->assertOk()
            ->assertJsonPath('data.opening', ['SYP' => '0.00', 'USD' => '0.00'])
            ->assertJsonPath('data.lines.0.doc_type', 'opening')
            ->assertJsonPath('data.lines.1.doc_type', 'receipt')
            ->assertJsonPath('data.lines.1.debit', '60.00')
            ->assertJsonPath('data.lines.1.balance', '160.00')
            ->assertJsonPath('data.lines.2.credit', '40.00')
            ->assertJsonPath('data.closing_balance', ['SYP' => '0.00', 'USD' => '120.00']);

        $this->shop('GET', "suppliers/{$supplier->id}/statement?from=2026-12-01")
            ->assertJsonPath('data.opening', ['SYP' => '0.00', 'USD' => '100.00'])
            ->assertJsonCount(2, 'data.lines')
            ->assertJsonPath('data.closing_balance.USD', '120.00');

        $this->shop('GET', "receipts?supplier_id={$supplier->id}")->assertJsonPath('meta.total', 1);
    }
}
