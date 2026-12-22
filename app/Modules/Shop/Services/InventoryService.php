<?php

namespace App\Modules\Shop\Services;

use App\Modules\Shop\Enums\Bucket;
use App\Modules\Shop\Enums\MovementType;
use App\Modules\Shop\Enums\StocktakeStatus;
use App\Modules\Shop\Enums\StocktakeType;
use App\Modules\Shop\Models\ShopSetting;
use App\Modules\Shop\Models\StockMovement;
use App\Modules\Shop\Models\Stocktake;
use App\Modules\Shop\Models\StocktakeLine;
use App\Modules\Shop\Models\Variant;
use App\Modules\Shop\Repositories\InventoryRepository;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * F15 §17.2 — writing off defective stock, and stocktakes.
 *
 * Stocktake: creating it copies the sellable quantity of every active variant
 * (system_qty). Posting adds a stocktake_adjust movement for each counted line whose
 * difference is not 0; lines left uncounted are ignored. Only one stocktake can be open.
 */
class InventoryService
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly InventoryRepository $inventory,
        private readonly AuditLogger $audit,
    ) {}

    /** Removes defective units for good. qty above the defective stock → 422 insufficient_stock. */
    public function writeOff(int $variantId, int $qty, ?string $reason): StockMovement
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($variantId, $qty, $reason) {
            $variant = $this->ledger->lock([$variantId])->get($variantId);
            $movement = $this->ledger->move($variant, MovementType::DefectiveWriteoff, Bucket::Defective, -$qty, note: $reason, docType: 'writeoff');
            $this->audit->log('shop.defective_written_off', $variant, ['qty' => $qty, 'reason' => $reason]);

            return $movement;
        });
    }

    public function startStocktake(StocktakeType $type, ?string $note): Stocktake
    {
        return DB::transaction(function () use ($type, $note) {
            // Serialize starts so two open stocktakes can never exist.
            ShopSetting::query()->lockForUpdate()->first();

            if ($this->inventory->hasOpenStocktake()) {
                throw ApiException::of(ErrorCode::StocktakeAlreadyOpen);
            }

            $stocktake = Stocktake::query()->create([
                'type' => $type,
                'status' => StocktakeStatus::Open,
                'note' => $note,
                'started_at' => now(),
                'created_by' => auth()->id(),
            ]);
            $stocktake->update(['no' => sprintf('ST-%06d', $stocktake->id)]);

            Variant::query()->where('active', true)->orderBy('id')->get(['id', 'qty_sellable'])
                ->each(fn (Variant $v) => StocktakeLine::query()->create([
                    'stocktake_id' => $stocktake->id,
                    'variant_id' => $v->id,
                    'system_qty' => $v->qty_sellable,
                ]));

            $this->audit->log('shop.stocktake_started', $stocktake, ref: $stocktake->no);

            return $this->inventory->findStocktakeOrFail($stocktake->id, withLines: true);
        });
    }

    public function count(Stocktake $stocktake, int $variantId, int $counted): StocktakeLine
    {
        $this->ensureOpen($stocktake);

        $line = $this->inventory->findLineOrFail($stocktake, $variantId);
        $line->update(['counted' => $counted]);

        return $line;
    }

    /**
     * @param  array<int, string>  $reasons  variant_id => reason for its difference
     * @return array{0: Stocktake, 1: int} the stocktake and how many movements were made
     */
    public function post(Stocktake $stocktake, array $reasons): array
    {
        return DB::transaction(function () use ($stocktake, $reasons) {
            $stocktake = Stocktake::query()->lockForUpdate()->findOrFail($stocktake->id);
            $this->ensureOpen($stocktake);

            $lines = StocktakeLine::query()->where('stocktake_id', $stocktake->id)->whereNotNull('counted')->get()
                ->filter(fn (StocktakeLine $line) => $line->diff() !== 0);
            $variants = $this->ledger->lock($lines->pluck('variant_id'));

            foreach ($lines as $line) {
                $reason = $reasons[$line->variant_id] ?? null;
                $line->update(['reason' => $reason]);

                $this->ledger->move($variants[$line->variant_id], MovementType::StocktakeAdjust, Bucket::Sellable, $line->diff(),
                    docType: 'stocktake', docId: $stocktake->id, docNo: $stocktake->no, note: $reason);
            }

            $stocktake->update(['status' => StocktakeStatus::Posted, 'posted_at' => now()]);
            $this->audit->log('shop.stocktake_posted', $stocktake, ['movements' => $lines->count()], ref: $stocktake->no);

            return [$this->inventory->findStocktakeOrFail($stocktake->id, withLines: true), $lines->count()];
        });
    }

    public function cancel(Stocktake $stocktake, ?string $note): Stocktake
    {
        $this->ensureOpen($stocktake);

        $stocktake->update(['status' => StocktakeStatus::Cancelled, 'cancelled_at' => now(), 'note' => $note ?? $stocktake->note]);
        $this->audit->log('shop.stocktake_cancelled', $stocktake, ref: $stocktake->no);

        return $this->inventory->findStocktakeOrFail($stocktake->id);
    }

    private function ensureOpen(Stocktake $stocktake): void
    {
        if ($stocktake->status !== StocktakeStatus::Open) {
            throw ApiException::of(ErrorCode::Conflict);
        }
    }

    /** A reason of at least 3 characters, or 422 reason_required. */
    public static function requireReason(?string $reason): string
    {
        $reason = trim((string) $reason);

        if (mb_strlen($reason) < 3) {
            throw ApiException::forField(ErrorCode::ReasonRequired, 'reason');
        }

        return $reason;
    }
}
