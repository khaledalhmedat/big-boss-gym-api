<?php

namespace Tests\Feature\Shop;

use App\Modules\Shop\Models\StockMovement;
use App\Modules\Shop\Models\Variant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/** F15 §17.2 — the stock ledger, write-offs, inventory and stocktakes. */
class InventoryTest extends ShopTestCase
{
    #[Test]
    public function the_movements_ledger_cannot_be_edited_or_deleted(): void
    {
        $this->stock($this->variant(), 3);
        $movement = StockMovement::query()->firstOrFail();

        $this->expectException(QueryException::class);
        DB::table('stock_movements')->where('id', $movement->id)->update(['qty' => 999]);
    }

    #[Test]
    public function movements_cannot_be_deleted_either(): void
    {
        $this->stock($this->variant(), 3);

        $this->expectException(QueryException::class);
        DB::table('stock_movements')->delete();
    }

    #[Test]
    public function inventory_shows_balances_low_stock_and_total_value(): void
    {
        $low = $this->variant(['sku' => 'LOW']);
        $plenty = $this->variant(['sku' => 'PLENTY']);
        $this->stock($low, 2, '10.00');
        $this->stock($plenty, 10, '25.00');

        $this->shop('GET', 'inventory')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('totals.value_usd', '270.00')
            ->assertJsonPath('data.0.sku', 'LOW')
            ->assertJsonPath('data.0.avg_cost_usd', '10.00');

        $this->shop('GET', 'inventory?low_stock=1')->assertJsonPath('meta.total', 1)->assertJsonPath('totals.value_usd', '20.00');

        $this->shop('GET', "movements?variant_id={$plenty->id}&type=purchase_receipt")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.seq', 1)
            ->assertJsonPath('data.0.qty', 10)
            ->assertJsonPath('data.0.qty_after', 10)
            ->assertJsonPath('data.0.bucket', 'sellable')
            ->assertJsonPath('data.0.unit_cost_usd', '25.00')
            ->assertJsonPath('data.0.created_by.id', $this->admin->id);
    }

    #[Test]
    public function defective_stock_is_written_off_with_a_reason(): void
    {
        $variant = $this->variant();
        $variant->forceFill(['qty_defective' => 2, 'avg_cost_usd' => '10'])->save();

        $this->assertApiError($this->shop('POST', 'inventory/write-off', ['variant_id' => $variant->id, 'qty' => 1, 'reason' => 'no']), 422, 'reason_required');
        $this->assertApiError($this->shop('POST', 'inventory/write-off', ['variant_id' => $variant->id, 'qty' => 3, 'reason' => 'Broken seal']), 422, 'insufficient_stock');

        $this->shop('POST', 'inventory/write-off', ['variant_id' => $variant->id, 'qty' => 2, 'reason' => 'Broken seal'])
            ->assertCreated()
            ->assertJsonPath('data.type', 'defective_writeoff')
            ->assertJsonPath('data.bucket', 'defective')
            ->assertJsonPath('data.qty', -2)
            ->assertJsonPath('data.note', 'Broken seal');

        $this->assertSame(0, $variant->refresh()->qty_defective);
        $this->shop('GET', 'inventory/defective')->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function a_stocktake_adjusts_only_counted_lines_with_a_difference(): void
    {
        $short = $this->variant(['sku' => 'SHORT']);
        $exact = $this->variant(['sku' => 'EXACT']);
        $uncounted = $this->variant(['sku' => 'UNCOUNTED']);
        foreach ([$short, $exact, $uncounted] as $v) {
            $this->stock($v, 10);
        }
        $this->variant(['sku' => 'INACTIVE', 'active' => false]);

        $id = $this->shop('POST', 'stocktakes', ['type' => 'periodic', 'note' => 'Year end'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.lines_count', 3)
            ->assertJsonPath('data.lines.0.system_qty', 10)
            ->assertJsonPath('data.lines.0.counted', null)
            ->json('data.id');

        $this->assertApiError($this->shop('POST', 'stocktakes', ['type' => 'periodic']), 409, 'stocktake_already_open');

        $this->shop('PUT', "stocktakes/{$id}/lines/{$short->id}", ['counted' => 7])->assertOk()->assertJsonPath('data.diff', -3);
        $this->shop('PUT', "stocktakes/{$id}/lines/{$exact->id}", ['counted' => 10])->assertOk()->assertJsonPath('data.diff', 0);
        $this->assertApiError($this->shop('PUT', "stocktakes/{$id}/lines/{$short->id}", ['counted' => -1]), 422, 'validation_failed');

        $this->shop('POST', "stocktakes/{$id}/post", ['reasons' => [['variant_id' => $short->id, 'reason' => 'Damaged boxes']]])
            ->assertOk()
            ->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.movements_count', 1);

        $this->assertSame(7, $short->refresh()->qty_sellable);
        $this->assertSame(10, $exact->refresh()->qty_sellable);
        $this->assertSame(10, $uncounted->refresh()->qty_sellable);
        $this->assertDatabaseHas('stock_movements', ['variant_id' => $short->id, 'type' => 'stocktake_adjust', 'qty' => -3, 'note' => 'Damaged boxes']);

        $this->assertApiError($this->shop('POST', "stocktakes/{$id}/post"), 409, 'conflict');
        $this->assertApiError($this->shop('PUT', "stocktakes/{$id}/lines/{$short->id}", ['counted' => 1]), 409, 'conflict');

        $this->shop('GET', 'stocktakes?status=posted')->assertJsonPath('meta.total', 1)->assertJsonMissingPath('data.0.lines');
    }

    #[Test]
    public function an_open_stocktake_can_be_cancelled_and_another_started(): void
    {
        $this->variant();
        $id = $this->shop('POST', 'stocktakes', ['type' => 'initial'])->json('data.id');

        $this->shop('POST', "stocktakes/{$id}/cancel", ['note' => 'Wrong day'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertApiError($this->shop('POST', "stocktakes/{$id}/cancel"), 409, 'conflict');

        $this->shop('POST', 'stocktakes', ['type' => 'periodic'])->assertCreated();
    }

    #[Test]
    public function stock_never_goes_below_zero(): void
    {
        $variant = $this->variant();

        $this->assertApiError($this->shop('POST', 'inventory/write-off', ['variant_id' => $variant->id, 'qty' => 1, 'reason' => 'Lost item']), 422, 'insufficient_stock');
        $this->assertSame(0, Variant::query()->find($variant->id)->qty_defective);
        $this->assertSame(0, StockMovement::query()->count());
    }
}
