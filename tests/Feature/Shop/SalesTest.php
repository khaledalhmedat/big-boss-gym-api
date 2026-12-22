<?php

namespace Tests\Feature\Shop;

use App\Modules\Shop\Models\Variant;
use PHPUnit\Framework\Attributes\Test;

/** F15 §17.4 — sales, voids and returns. */
class SalesTest extends ShopTestCase
{
    private Variant $whey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->whey = $this->variant(['sku' => 'WHEY']);
        $this->stock($this->whey, 10, '20.00');
    }

    private function sell(int $qty = 3, string $price = '55'): array
    {
        return $this->shop('POST', 'sales', [
            'currency' => 'USD', 'method' => 'cash', 'note' => 'Walk-in',
            'lines' => [['variant_id' => $this->whey->id, 'qty' => $qty, 'unit_price' => $price]],
        ])->assertCreated()->json('data');
    }

    #[Test]
    public function a_sale_takes_stock_and_keeps_the_cost(): void
    {
        $sale = $this->sell(3, '55.50');

        $this->assertSame('completed', $sale['status']);
        $this->assertSame('166.50', $sale['total']);
        $this->assertSame('13000.00', $sale['rate']); // the shop's default rate
        $this->assertSame($this->admin->id, $sale['cashier']['id']);
        $this->assertSame(3, $sale['lines'][0]['qty']);
        $this->assertSame(7, $this->whey->refresh()->qty_sellable);
        $this->assertDatabaseHas('sale_lines', ['sale_id' => $sale['id'], 'unit_cost_usd' => '20.0000']);
        $this->assertDatabaseHas('stock_movements', ['variant_id' => $this->whey->id, 'type' => 'sale', 'qty' => -3, 'doc_no' => $sale['no']]);
    }

    #[Test]
    public function changing_a_sale_later_keeps_its_sale_time(): void
    {
        // Regression: on MariaDB sold_at used to be rewritten on every update of the row.
        $this->travelTo('2026-12-20 09:00:00');
        $sale = $this->sell(1);
        $this->assertSame('2026-12-20T09:00:00Z', $sale['sold_at']);

        $this->travelTo('2026-12-21 15:00:00');
        $this->shop('POST', "sales/{$sale['id']}/void", ['reason' => 'Cashier mistake'])->assertOk()
            ->assertJsonPath('data.sold_at', '2026-12-20T09:00:00Z');
    }

    #[Test]
    public function selling_more_than_available_is_refused(): void
    {
        $this->whey->forceFill(['qty_reserved' => 8])->save(); // reserved by orders

        $this->assertApiError($this->shop('POST', 'sales', [
            'currency' => 'USD', 'method' => 'cash', 'lines' => [['variant_id' => $this->whey->id, 'qty' => 3, 'unit_price' => '55']],
        ]), 422, 'insufficient_stock');

        $this->assertSame(10, $this->whey->refresh()->qty_sellable);
    }

    #[Test]
    public function voiding_returns_what_was_not_returned_yet(): void
    {
        $sale = $this->sell(5);
        $this->shop('POST', "sales/{$sale['id']}/returns", ['reason' => 'Wrong flavor', 'lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'qty' => 2, 'condition' => 'resaleable']]])
            ->assertCreated();

        $this->assertApiError($this->shop('POST', "sales/{$sale['id']}/void", ['reason' => '']), 422, 'reason_required');
        $this->shop('POST', "sales/{$sale['id']}/void", ['reason' => 'Cashier mistake'])->assertOk()->assertJsonPath('data.status', 'voided');

        $this->assertSame(10, $this->whey->refresh()->qty_sellable);
        $this->assertDatabaseHas('stock_movements', ['type' => 'sale_void', 'qty' => 3]);

        $this->assertApiError($this->shop('POST', "sales/{$sale['id']}/void", ['reason' => 'Again please']), 409, 'document_voided');
        $this->assertApiError(
            $this->shop('POST', "sales/{$sale['id']}/returns", ['reason' => 'Late return', 'lines' => [['sale_line_id' => $sale['lines'][0]['id'], 'qty' => 1, 'condition' => 'resaleable']]]),
            409,
            'document_voided',
        );
    }

    #[Test]
    public function returns_go_to_sellable_or_defective_and_never_exceed_what_was_sold(): void
    {
        $sale = $this->sell(4, '55');
        $line = $sale['lines'][0]['id'];

        $this->shop('POST', "sales/{$sale['id']}/returns", ['reason' => 'Damaged box', 'lines' => [['sale_line_id' => $line, 'qty' => 1, 'condition' => 'defective']]])
            ->assertCreated()
            ->assertJsonPath('data.sale_no', $sale['no'])
            ->assertJsonPath('data.refund_total', '55.00')
            ->assertJsonPath('data.lines.0.condition', 'defective');
        $this->shop('POST', "sales/{$sale['id']}/returns", ['reason' => 'Changed mind', 'lines' => [['sale_line_id' => $line, 'qty' => 2, 'condition' => 'resaleable']]])
            ->assertCreated();

        $this->whey->refresh();
        $this->assertSame(8, $this->whey->qty_sellable);
        $this->assertSame(1, $this->whey->qty_defective);

        $this->assertApiError(
            $this->shop('POST', "sales/{$sale['id']}/returns", ['reason' => 'One more', 'lines' => [['sale_line_id' => $line, 'qty' => 2, 'condition' => 'resaleable']]]),
            422,
            'validation_failed',
        )->assertJsonValidationErrors(['lines.0.qty']);
        $this->assertApiError(
            $this->shop('POST', "sales/{$sale['id']}/returns", ['reason' => 'ok', 'lines' => [['sale_line_id' => $line, 'qty' => 1, 'condition' => 'resaleable']]]),
            422,
            'reason_required',
        );

        $this->shop('GET', "sales/{$sale['id']}")->assertJsonPath('data.lines.0.returned_qty', 3)->assertJsonCount(2, 'data.returns');
        $this->shop('GET', 'returns')->assertJsonPath('meta.total', 2);
    }

    #[Test]
    public function sales_are_listed_and_searched_by_invoice_number(): void
    {
        $first = $this->sell(1);
        $second = $this->sell(1);
        $this->shop('POST', "sales/{$second['id']}/void", ['reason' => 'Test sale']);

        $this->shop('GET', 'sales')->assertJsonPath('meta.total', 2)->assertJsonMissingPath('data.0.lines');
        $this->shop('GET', 'sales?status=voided')->assertJsonPath('meta.total', 1);
        $this->shop('GET', 'sales?q='.$first['no'])->assertJsonPath('data.0.id', $first['id']);
    }
}
