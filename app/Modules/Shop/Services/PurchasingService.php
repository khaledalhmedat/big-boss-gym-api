<?php

namespace App\Modules\Shop\Services;

use App\Modules\Gym\Enums\PaymentMethod;
use App\Modules\Shop\Enums\Bucket;
use App\Modules\Shop\Enums\MovementType;
use App\Modules\Shop\Enums\PurchaseStatus;
use App\Modules\Shop\Models\Purchase;
use App\Modules\Shop\Models\PurchaseLine;
use App\Modules\Shop\Models\Receipt;
use App\Modules\Shop\Models\ReceiptLine;
use App\Modules\Shop\Models\ShopSetting;
use App\Modules\Shop\Models\Supplier;
use App\Modules\Shop\Models\SupplierLedgerEntry;
use App\Modules\Shop\Models\SupplierPayment;
use App\Modules\Shop\Repositories\PurchasingRepository;
use App\Support\Audit\AuditLogger;
use App\Support\Enums\ErrorCode;
use App\Support\Exceptions\ApiException;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * F15 §17.3 — suppliers, purchase orders, receiving and paying suppliers.
 *
 * - Receiving adds stock (purchase_receipt), moves the USD average cost (unit_cost converted
 *   with the purchase's rate) and raises what we owe the supplier by qty × unit_cost in the
 *   purchase currency. Receiving more than is left → 422 over_receipt.
 * - A purchase can be cancelled only while nothing was received (else 409 conflict).
 * - A payment settles part of the debt in one currency; settling more than is owed → 422 over_payment.
 */
class PurchasingService
{
    public function __construct(
        private readonly PurchasingRepository $purchasing,
        private readonly StockLedger $ledger,
        private readonly AuditLogger $audit,
    ) {}

    public function saveSupplier(Supplier $supplier, array $data): Supplier
    {
        $isNew = ! $supplier->exists;
        $supplier->fill([
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'note' => $data['note'] ?? null,
            'active' => (bool) ($data['active'] ?? true),
        ])->save();
        $this->audit->log($isNew ? 'shop.supplier_created' : 'shop.supplier_updated', $supplier);

        return $supplier;
    }

    /** One opening balance per currency. Positive = we owe the supplier, negative = they owe us. */
    public function opening(Supplier $supplier, string $currency, string $amount, string $date): SupplierLedgerEntry
    {
        return DB::transaction(function () use ($supplier, $currency, $amount, $date) {
            Supplier::query()->whereKey($supplier->id)->lockForUpdate()->first();

            if ($this->purchasing->hasOpening($supplier->id, $currency)) {
                throw ApiException::of(ErrorCode::Conflict);
            }

            $negative = str_starts_with($amount, '-');
            $value = Money::of(ltrim($amount, '-'));
            $entry = $this->purchasing->addLedgerEntry([
                'supplier_id' => $supplier->id,
                'date' => $date,
                'currency' => $currency,
                'doc_type' => 'opening',
                'description' => 'Opening balance',
                'debit' => $negative ? '0.00' : $value,
                'credit' => $negative ? $value : '0.00',
            ]);
            $this->audit->log('shop.supplier_opening', $supplier, ['currency' => $currency, 'amount' => $amount]);

            return $entry;
        });
    }

    /** @return array{opening: array, lines: list<array>, closing_balance: array} */
    public function statement(Supplier $supplier, ?string $from, ?string $to): array
    {
        $opening = $from ? $this->purchasing->balances([$supplier->id], $from)[$supplier->id] : ['SYP' => '0.00', 'USD' => '0.00'];
        $running = $opening;
        $lines = [];

        foreach ($this->purchasing->ledgerBetween($supplier->id, $from, $to) as $entry) {
            $currency = $entry->currency->value;
            $running[$currency] = bcadd(bcsub($running[$currency], $entry->credit, 2), $entry->debit, 2);
            $lines[] = [
                'date' => $entry->date->toDateString(),
                'currency' => $currency,
                'doc_type' => $entry->doc_type,
                'doc_no' => $entry->doc_no,
                'description' => $entry->description,
                'debit' => $entry->debit,
                'credit' => $entry->credit,
                'balance' => $running[$currency],
            ];
        }

        return ['opening' => $opening, 'lines' => $lines, 'closing_balance' => $running];
    }

    public function createPurchase(array $data): Purchase
    {
        return DB::transaction(function () use ($data) {
            $purchase = Purchase::query()->create([
                'supplier_id' => (int) $data['supplier_id'],
                'date' => $data['date'],
                'currency' => $data['currency'],
                'rate' => isset($data['rate']) ? Money::of($data['rate']) : ShopSetting::current()->default_rate,
                'supplier_ref' => $data['supplier_ref'] ?? null,
                'note' => $data['note'] ?? null,
                'status' => PurchaseStatus::Open,
                'created_by' => auth()->id(),
            ]);
            $purchase->update(['no' => sprintf('PO-%06d', $purchase->id)]);

            foreach ($data['lines'] as $line) {
                PurchaseLine::query()->create([
                    'purchase_id' => $purchase->id,
                    'variant_id' => (int) $line['variant_id'],
                    'qty' => (int) $line['qty'],
                    'unit_cost' => Money::of($line['unit_cost']),
                ]);
            }

            $this->audit->log('shop.purchase_created', $purchase, ref: $purchase->no);

            return $this->purchasing->findPurchaseOrFail($purchase->id);
        });
    }

    public function receive(Purchase $purchase, array $data): Receipt
    {
        return DB::transaction(function () use ($purchase, $data) {
            $purchase = $this->purchasing->findPurchaseOrFail($purchase->id, lock: true);

            if ($purchase->status === PurchaseStatus::Cancelled) {
                throw ApiException::of(ErrorCode::Conflict);
            }

            /** @var Collection<int, PurchaseLine> $lines */
            $lines = $purchase->lines->keyBy('id');
            foreach ($data['lines'] as $i => $item) {
                $line = $lines->get((int) $item['purchase_line_id'])
                    ?? throw ApiException::forField(ErrorCode::ValidationFailed, "lines.{$i}.purchase_line_id", __('errors.line_not_in_document'));

                if ((int) $item['qty'] > $line->qty - $line->received_qty) {
                    throw ApiException::forField(ErrorCode::OverReceipt, "lines.{$i}.qty");
                }
            }

            $receipt = Receipt::query()->create([
                'purchase_id' => $purchase->id,
                'supplier_id' => $purchase->supplier_id,
                'date' => $data['date'],
                'note' => $data['note'] ?? null,
                'created_by' => auth()->id(),
            ]);
            $receipt->update(['no' => sprintf('RC-%06d', $receipt->id)]);

            $variants = $this->ledger->lock(collect($data['lines'])->map(fn ($item) => $lines[(int) $item['purchase_line_id']]->variant_id));
            $currency = $purchase->currency->value;
            $debt = '0.00';

            foreach ($data['lines'] as $item) {
                $line = $lines[(int) $item['purchase_line_id']];
                $qty = (int) $item['qty'];

                ReceiptLine::query()->create(['receipt_id' => $receipt->id, 'purchase_line_id' => $line->id, 'variant_id' => $line->variant_id, 'qty' => $qty]);
                $line->increment('received_qty', $qty);

                $this->ledger->move($variants[$line->variant_id], MovementType::PurchaseReceipt, Bucket::Sellable, $qty,
                    unitCostUsd: Money::convert($line->unit_cost, $currency, 'USD', $purchase->rate, 4),
                    docType: 'receipt', docId: $receipt->id, docNo: $receipt->no);

                $debt = bcadd($debt, Money::mul((string) $qty, $line->unit_cost), 2);
            }

            $this->purchasing->addLedgerEntry([
                'supplier_id' => $purchase->supplier_id,
                'date' => $data['date'],
                'currency' => $currency,
                'doc_type' => 'receipt',
                'doc_id' => $receipt->id,
                'doc_no' => $receipt->no,
                'description' => "Receipt for {$purchase->no}",
                'debit' => $debt,
                'credit' => '0.00',
            ]);

            $fullyReceived = PurchaseLine::query()->where('purchase_id', $purchase->id)->whereColumn('received_qty', '<', 'qty')->doesntExist();
            $purchase->update(['status' => $fullyReceived ? PurchaseStatus::Received : PurchaseStatus::Partial]);

            $this->audit->log('shop.purchase_received', $purchase, ['receipt' => $receipt->no, 'amount' => $debt, 'currency' => $currency], ref: $receipt->no);

            return $receipt->load(['supplier:id,name', 'purchase:id,no', 'lines.variant.product:id,name']);
        });
    }

    public function cancel(Purchase $purchase, ?string $reason): Purchase
    {
        $reason = InventoryService::requireReason($reason);

        return DB::transaction(function () use ($purchase, $reason) {
            $purchase = $this->purchasing->findPurchaseOrFail($purchase->id, lock: true);

            // Only an open purchase with nothing received can be cancelled.
            if ($purchase->status !== PurchaseStatus::Open || $purchase->lines->sum('received_qty') > 0) {
                throw ApiException::of(ErrorCode::Conflict);
            }

            $purchase->update(['status' => PurchaseStatus::Cancelled, 'cancel_reason' => $reason]);
            $this->audit->log('shop.purchase_cancelled', $purchase, ['reason' => $reason], ref: $purchase->no);

            return $this->purchasing->findPurchaseOrFail($purchase->id);
        });
    }

    /** @return array{0: SupplierPayment, 1: array{SYP: string, USD: string}} the payment and the new balance */
    public function pay(array $data): array
    {
        return DB::transaction(function () use ($data) {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail((int) $data['supplier_id']);
            $rate = isset($data['rate']) ? Money::of($data['rate']) : ShopSetting::current()->default_rate;
            $amount = Money::of($data['amount']);
            $settled = Money::convert($amount, $data['pay_currency'], $data['settle_currency'], $rate);

            if (bccomp($settled, $this->purchasing->balanceOf($supplier->id)[$data['settle_currency']], 2) > 0) {
                throw ApiException::forField(ErrorCode::OverPayment, 'amount');
            }

            $payment = SupplierPayment::query()->create([
                'supplier_id' => $supplier->id,
                'date' => $data['date'],
                'pay_currency' => $data['pay_currency'],
                'amount' => $amount,
                'settle_currency' => $data['settle_currency'],
                'settled' => $settled,
                'rate' => $rate,
                'method' => PaymentMethod::from($data['method']),
                'note' => $data['note'] ?? null,
                'created_by' => auth()->id(),
            ]);
            $payment->update(['no' => sprintf('SP-%06d', $payment->id)]);

            $this->purchasing->addLedgerEntry([
                'supplier_id' => $supplier->id,
                'date' => $data['date'],
                'currency' => $data['settle_currency'],
                'doc_type' => 'payment',
                'doc_id' => $payment->id,
                'doc_no' => $payment->no,
                'description' => "Payment {$amount} {$data['pay_currency']}",
                'debit' => '0.00',
                'credit' => $settled,
            ]);

            $this->audit->log('shop.supplier_paid', $supplier, ['payment' => $payment->no, 'settled' => $settled, 'currency' => $data['settle_currency']], ref: $payment->no);

            return [$payment->load('supplier:id,name'), $this->purchasing->balanceOf($supplier->id)];
        });
    }
}
