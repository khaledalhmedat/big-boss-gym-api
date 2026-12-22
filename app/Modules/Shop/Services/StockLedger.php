<?php

namespace App\Modules\Shop\Services;

use App\Modules\Shop\Enums\Bucket;
use App\Modules\Shop\Enums\MovementType;
use App\Modules\Shop\Models\StockMovement;
use App\Modules\Shop\Models\Variant;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use Illuminate\Support\Collection;

/**
 * The only way stock changes. Every call writes one stock_movements row and updates the
 * variant's running balance in the same transaction.
 *
 * Average cost (USD) is a moving average over everything on hand (sellable + defective):
 * it changes only when stock comes IN with a known cost (receipts, returns, voids).
 * Stock going out leaves it unchanged.
 *
 * Callers must run inside DB::transaction() and lock the variants first with lock().
 */
class StockLedger
{
    /**
     * Locks the variants (in id order, so two requests never deadlock) and returns them by id.
     *
     * @param  iterable<int>  $variantIds
     * @return Collection<int, Variant>
     */
    public function lock(iterable $variantIds): Collection
    {
        $ids = collect($variantIds)->map(fn ($id) => (int) $id)->unique()->sort()->values();

        return Variant::query()->with('product:id,name')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * Records one movement.
     *
     * @param  int  $qty  signed: + in, - out
     * @param  string|null  $unitCostUsd  cost of incoming units; null = the current average cost
     *
     * @throws ApiException 422 insufficient_stock when a balance would go below zero
     */
    public function move(
        Variant $variant,
        MovementType $type,
        Bucket $bucket,
        int $qty,
        ?string $unitCostUsd = null,
        ?string $docType = null,
        ?int $docId = null,
        ?string $docNo = null,
        ?string $note = null,
    ): StockMovement {
        $column = 'qty_'.$bucket->value;
        $after = $variant->{$column} + $qty;

        if ($after < 0) {
            throw ApiException::of(ErrorCode::InsufficientStock, ['variant_id' => [$variant->label().': '.__('errors.insufficient_stock')]]);
        }

        $cost = $unitCostUsd ?? $variant->avg_cost_usd;

        // Incoming stock with a cost moves the average (reservations do not count as stock).
        if ($qty > 0 && $unitCostUsd !== null && $bucket !== Bucket::Reserved) {
            $onHand = $variant->qty_sellable + $variant->qty_defective;
            $total = $onHand + $qty;
            $variant->avg_cost_usd = bcdiv(
                bcadd(bcmul((string) $onHand, $variant->avg_cost_usd, 10), bcmul((string) $qty, $unitCostUsd, 10), 10),
                (string) $total,
                4,
            );
        }

        $variant->{$column} = $after;
        $variant->last_seq++;
        $variant->save();

        return StockMovement::query()->create([
            'variant_id' => $variant->id,
            'seq' => $variant->last_seq,
            'type' => $type,
            'bucket' => $bucket,
            'qty' => $qty,
            'unit_cost_usd' => $cost,
            'qty_after' => $after,
            'doc_type' => $docType,
            'doc_id' => $docId,
            'doc_no' => $docNo,
            'note' => $note,
            'created_by' => auth()->id(),
            'created_at' => now(),
        ]);
    }
}
