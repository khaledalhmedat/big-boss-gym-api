<?php

namespace App\Modules\Shop\Repositories;

use App\Modules\Shop\Enums\OrderStatus;
use App\Modules\Shop\Enums\PurchaseStatus;
use App\Modules\Shop\Enums\SaleStatus;
use App\Modules\Shop\Models\Order;
use App\Modules\Shop\Models\Purchase;
use App\Modules\Shop\Models\Sale;
use App\Modules\Shop\Models\Supplier;
use App\Modules\Shop\Models\Variant;
use App\Support\Audit\AuditLog;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;

/** F17 — the queries behind the shop dashboard, reports, verify and audit. */
class ShopReportRepository
{
    /**
     * Lines of completed (not voided) sales sold in [from, to), with what each sale was in.
     * returned_qty is read so reports can count what was kept, net of returns.
     */
    public function saleLines(CarbonInterface $from, CarbonInterface $to): BaseCollection
    {
        return DB::table('sale_lines')
            ->join('sales', 'sales.id', '=', 'sale_lines.sale_id')
            ->where('sales.status', SaleStatus::Completed->value)
            ->where('sales.sold_at', '>=', $from)
            ->where('sales.sold_at', '<', $to)
            ->orderBy('sales.sold_at')
            ->get([
                'sale_lines.variant_id', 'sale_lines.qty', 'sale_lines.returned_qty', 'sale_lines.unit_price', 'sale_lines.unit_cost_usd',
                'sales.id as sale_id', 'sales.currency', 'sales.rate', 'sales.sold_at',
            ]);
    }

    /** @param  list<int>  $ids */
    public function variantsById(array $ids): Collection
    {
        return Variant::query()->with('product:id,name')->whereIn('id', $ids)->get()->keyBy('id');
    }

    /** Variants with sellable stock, for the valuation. */
    public function stockOnHand(): Collection
    {
        return Variant::query()->with('product:id,name')->where('qty_sellable', '>', 0)->orderBy('product_id')->orderBy('id')->get();
    }

    /** Active variants with nothing left to sell (sellable − reserved ≤ 0). */
    public function outOfStock(?int $limit = null): Collection
    {
        return Variant::query()
            ->with('product:id,name')
            ->where('active', true)
            ->whereColumn('qty_sellable', '<=', 'qty_reserved')
            ->orderBy('id')
            ->when($limit, fn ($q, int $n) => $q->limit($n))
            ->get();
    }

    public function outOfStockCount(): int
    {
        return Variant::query()->where('active', true)->whereColumn('qty_sellable', '<=', 'qty_reserved')->count();
    }

    public function pendingReceiptCount(): int
    {
        return Purchase::query()->whereIn('status', [PurchaseStatus::Open, PurchaseStatus::Partial])->count();
    }

    public function newOrdersCount(): int
    {
        return Order::query()->where('status', OrderStatus::Pending)->count();
    }

    public function recentSales(int $limit): Collection
    {
        return Sale::query()->with('cashier:id,name')->orderByDesc('sold_at')->orderByDesc('id')->limit($limit)->get();
    }

    public function suppliers(): Collection
    {
        return Supplier::query()->orderBy('name')->get(['id', 'name']);
    }

    /** Ledger sums per supplier, currency and document type (opening | receipt | payment). */
    public function supplierLedgerSums(): BaseCollection
    {
        return DB::table('supplier_ledger')
            ->groupBy('supplier_id', 'currency', 'doc_type')
            ->selectRaw('supplier_id, currency, doc_type, SUM(debit) AS debit, SUM(credit) AS credit')
            ->get();
    }

    /** Σ qty of every variant's movements, per bucket. */
    public function movementSums(): BaseCollection
    {
        return DB::table('stock_movements')
            ->groupBy('variant_id', 'bucket')
            ->selectRaw('variant_id, bucket, SUM(qty) AS total')
            ->get();
    }

    public function allVariants(): Collection
    {
        return Variant::query()->with('product:id,name')->orderBy('id')->get();
    }

    public function audit(int $perPage, int $page): LengthAwarePaginator
    {
        return AuditLog::query()->with('user:id,name')->orderByDesc('id')->paginate(perPage: $perPage, page: $page);
    }
}
