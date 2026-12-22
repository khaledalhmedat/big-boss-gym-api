<?php

namespace App\Modules\Shop\Services;

use App\Modules\Gym\Enums\PaymentMethod;
use App\Modules\Shop\Enums\Bucket;
use App\Modules\Shop\Enums\MovementType;
use App\Modules\Shop\Enums\ReturnCondition;
use App\Modules\Shop\Enums\SaleStatus;
use App\Modules\Shop\Models\Sale;
use App\Modules\Shop\Models\SaleLine;
use App\Modules\Shop\Models\SaleReturn;
use App\Modules\Shop\Models\SaleReturnLine;
use App\Modules\Shop\Models\ShopSetting;
use App\Modules\Shop\Repositories\SaleRepository;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * F15 §17.4 — sales at the counter, voiding them, and returns.
 *
 * - A sale takes stock from sellable (minus what orders reserved): not enough → 422 insufficient_stock.
 *   Each line keeps the average cost at that moment, for profit reports.
 * - Voiding puts every unit not yet returned back into stock (sale_void). Twice → 409 document_voided.
 * - A return sends units back to sellable (resaleable) or to defective; at most qty − returned_qty
 *   per line. Returns on a voided sale → 409 document_voided.
 */
class SaleService
{
    public function __construct(
        private readonly SaleRepository $sales,
        private readonly StockLedger $ledger,
        private readonly AuditLogger $audit,
    ) {}

    public function create(array $data, ?int $orderId = null): Sale
    {
        return DB::transaction(function () use ($data, $orderId) {
            $variants = $this->ledger->lock(collect($data['lines'])->pluck('variant_id'));

            foreach ($data['lines'] as $i => $line) {
                $variant = $variants[(int) $line['variant_id']];
                if ((int) $line['qty'] > $variant->available()) {
                    throw ApiException::of(ErrorCode::InsufficientStock, ["lines.{$i}.qty" => [$variant->label().': '.__('errors.insufficient_stock')]]);
                }
            }

            $total = collect($data['lines'])->reduce(fn (string $sum, $line) => bcadd($sum, Money::mul((string) $line['qty'], Money::of($line['unit_price'])), 2), '0.00');

            $sale = Sale::query()->create([
                'sold_at' => now(),
                'currency' => $data['currency'],
                'rate' => isset($data['rate']) ? Money::of($data['rate']) : ShopSetting::current()->default_rate,
                'total' => $total,
                'method' => PaymentMethod::from($data['method']),
                'note' => $data['note'] ?? null,
                'status' => SaleStatus::Completed,
                'order_id' => $orderId,
                'cashier_id' => auth()->id(),
            ]);
            $sale->update(['no' => sprintf('INV-%06d', $sale->id)]);

            foreach ($data['lines'] as $line) {
                $variant = $variants[(int) $line['variant_id']];

                SaleLine::query()->create([
                    'sale_id' => $sale->id,
                    'variant_id' => $variant->id,
                    'qty' => (int) $line['qty'],
                    'unit_price' => Money::of($line['unit_price']),
                    'unit_cost_usd' => $variant->avg_cost_usd,
                ]);

                $this->ledger->move($variant, MovementType::Sale, Bucket::Sellable, -(int) $line['qty'],
                    docType: 'sale', docId: $sale->id, docNo: $sale->no);
            }

            $this->audit->log('shop.sale_created', $sale, ['total' => $total, 'currency' => $data['currency']], ref: $sale->no);

            return $this->sales->findOrFail($sale->id);
        });
    }

    public function void(Sale $sale, ?string $reason): Sale
    {
        $reason = InventoryService::requireReason($reason);

        return DB::transaction(function () use ($sale, $reason) {
            $sale = $this->sales->findOrFail($sale->id, lock: true);

            if ($sale->status === SaleStatus::Voided) {
                throw ApiException::of(ErrorCode::DocumentVoided);
            }

            $variants = $this->ledger->lock($sale->lines->pluck('variant_id'));

            foreach ($sale->lines as $line) {
                $remaining = $line->qty - $line->returned_qty;

                if ($remaining > 0) {
                    $this->ledger->move($variants[$line->variant_id], MovementType::SaleVoid, Bucket::Sellable, $remaining,
                        unitCostUsd: $line->unit_cost_usd, docType: 'sale', docId: $sale->id, docNo: $sale->no, note: $reason);
                }
            }

            $sale->update(['status' => SaleStatus::Voided, 'void_reason' => $reason, 'voided_at' => now()]);
            $this->audit->log('shop.sale_voided', $sale, ['reason' => $reason], ref: $sale->no);

            return $this->sales->findOrFail($sale->id);
        });
    }

    public function returnItems(Sale $sale, array $data): SaleReturn
    {
        $reason = InventoryService::requireReason($data['reason'] ?? null);

        return DB::transaction(function () use ($sale, $data, $reason) {
            $sale = $this->sales->findOrFail($sale->id, lock: true);

            if ($sale->status === SaleStatus::Voided) {
                throw ApiException::of(ErrorCode::DocumentVoided);
            }

            $lines = $sale->lines->keyBy('id');
            foreach ($data['lines'] as $i => $item) {
                $line = $lines->get((int) $item['sale_line_id'])
                    ?? throw ApiException::forField(ErrorCode::ValidationFailed, "lines.{$i}.sale_line_id", __('errors.line_not_in_document'));

                if ((int) $item['qty'] > $line->qty - $line->returned_qty) {
                    throw ApiException::forField(ErrorCode::ValidationFailed, "lines.{$i}.qty", __('errors.return_over_sold'));
                }
            }

            $refund = collect($data['lines'])->reduce(
                fn (string $sum, $item) => bcadd($sum, Money::mul((string) $item['qty'], $lines[(int) $item['sale_line_id']]->unit_price), 2),
                '0.00',
            );

            $return = SaleReturn::query()->create([
                'sale_id' => $sale->id,
                'reason' => $reason,
                'currency' => $sale->currency,
                'refund_total' => $refund,
                'created_by' => auth()->id(),
            ]);
            $return->update(['no' => sprintf('SR-%06d', $return->id)]);

            $variants = $this->ledger->lock(collect($data['lines'])->map(fn ($item) => $lines[(int) $item['sale_line_id']]->variant_id));

            foreach ($data['lines'] as $item) {
                $line = $lines[(int) $item['sale_line_id']];
                $qty = (int) $item['qty'];
                $condition = ReturnCondition::from($item['condition']);

                SaleReturnLine::query()->create([
                    'sale_return_id' => $return->id,
                    'sale_line_id' => $line->id,
                    'variant_id' => $line->variant_id,
                    'qty' => $qty,
                    'condition' => $condition,
                ]);
                $line->increment('returned_qty', $qty);

                $this->ledger->move($variants[$line->variant_id], MovementType::SaleReturn,
                    $condition === ReturnCondition::Resaleable ? Bucket::Sellable : Bucket::Defective, $qty,
                    unitCostUsd: $line->unit_cost_usd, docType: 'sale_return', docId: $return->id, docNo: $return->no, note: $reason);
            }

            $this->audit->log('shop.sale_returned', $sale, ['return' => $return->no, 'refund' => $refund], ref: $return->no);

            return $return->load(['sale:id,no', 'lines.variant.product:id,name']);
        });
    }
}
