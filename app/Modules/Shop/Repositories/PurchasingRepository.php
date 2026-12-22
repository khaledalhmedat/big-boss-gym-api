<?php

namespace App\Modules\Shop\Repositories;

use App\Modules\Shop\Models\Purchase;
use App\Modules\Shop\Models\Receipt;
use App\Modules\Shop\Models\Supplier;
use App\Modules\Shop\Models\SupplierLedgerEntry;
use App\Modules\Shop\Models\SupplierPayment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Suppliers, their ledger, purchases, receipts and supplier payments. */
class PurchasingRepository
{
    private const VARIANT = 'variant.product:id,name';

    // ---- Suppliers & ledger -------------------------------------------------

    public function suppliers(?string $search, int $perPage, int $page): LengthAwarePaginator
    {
        return Supplier::query()
            ->when($search, fn (Builder $q, string $s) => $q->where(fn (Builder $w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")))
            ->orderByDesc('active')
            ->orderBy('name')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findSupplierOrFail(int $id): Supplier
    {
        return Supplier::query()->findOrFail($id);
    }

    /**
     * What we owe each supplier, per currency (positive = we owe them).
     *
     * @param  list<int>  $supplierIds
     * @return array<int, array{SYP: string, USD: string}>
     */
    public function balances(array $supplierIds, ?string $before = null): array
    {
        $rows = SupplierLedgerEntry::query()
            ->whereIn('supplier_id', $supplierIds)
            ->when($before, fn (Builder $q, string $date) => $q->whereDate('date', '<', $date))
            ->groupBy('supplier_id', 'currency')
            ->selectRaw('supplier_id, currency, SUM(debit) - SUM(credit) AS balance')
            ->get();

        $balances = array_fill_keys($supplierIds, ['SYP' => '0.00', 'USD' => '0.00']);
        foreach ($rows as $row) {
            $balances[$row->supplier_id][$row->currency->value] = bcadd((string) $row->balance, '0', 2);
        }

        return $balances;
    }

    public function balanceOf(int $supplierId): array
    {
        return $this->balances([$supplierId])[$supplierId];
    }

    public function hasOpening(int $supplierId, string $currency): bool
    {
        return SupplierLedgerEntry::query()->where('supplier_id', $supplierId)->where('currency', $currency)->where('doc_type', 'opening')->exists();
    }

    public function ledgerBetween(int $supplierId, ?string $from, ?string $to): Collection
    {
        return SupplierLedgerEntry::query()
            ->where('supplier_id', $supplierId)
            ->when($from, fn (Builder $q, string $d) => $q->whereDate('date', '>=', $d))
            ->when($to, fn (Builder $q, string $d) => $q->whereDate('date', '<=', $d))
            ->orderBy('date')
            ->orderBy('id')
            ->get();
    }

    public function addLedgerEntry(array $data): SupplierLedgerEntry
    {
        return SupplierLedgerEntry::query()->create($data + ['created_at' => now()]);
    }

    // ---- Purchases ----------------------------------------------------------

    /** @param  array{status?: ?string, supplier_id?: ?int, from?: ?string, to?: ?string}  $filters */
    public function purchases(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return Purchase::query()
            ->with(['supplier:id,name', 'lines'])
            ->when($filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($filters['supplier_id'] ?? null, fn (Builder $q, $id) => $q->where('supplier_id', $id))
            ->when($filters['from'] ?? null, fn (Builder $q, string $d) => $q->whereDate('date', '>=', $d))
            ->when($filters['to'] ?? null, fn (Builder $q, string $d) => $q->whereDate('date', '<=', $d))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findPurchaseOrFail(int $id, bool $lock = false): Purchase
    {
        return Purchase::query()
            ->with(['supplier:id,name', 'lines.'.self::VARIANT, 'receipts.lines.'.self::VARIANT, 'receipts.supplier:id,name', 'receipts.purchase:id,no'])
            ->when($lock, fn (Builder $q) => $q->lockForUpdate())
            ->findOrFail($id);
    }

    // ---- Receipts & payments ------------------------------------------------

    public function receipts(?int $supplierId, int $perPage, int $page): LengthAwarePaginator
    {
        return Receipt::query()
            ->with(['supplier:id,name', 'purchase:id,no', 'lines.'.self::VARIANT])
            ->when($supplierId, fn (Builder $q, int $id) => $q->where('supplier_id', $id))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function payments(?int $supplierId, int $perPage, int $page): LengthAwarePaginator
    {
        return SupplierPayment::query()
            ->with('supplier:id,name')
            ->when($supplierId, fn (Builder $q, int $id) => $q->where('supplier_id', $id))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }
}
