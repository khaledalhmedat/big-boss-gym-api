<?php

namespace App\Modules\Shop\Repositories;

use App\Modules\Shop\Models\StockMovement;
use App\Modules\Shop\Models\Stocktake;
use App\Modules\Shop\Models\StocktakeLine;
use App\Modules\Shop\Models\Variant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Stock balances, the movements ledger and stocktakes. */
class InventoryRepository
{
    /** @param  array{q?: ?string, category_id?: ?int, low_stock?: ?string}  $filters */
    private function filtered(array $filters): Builder
    {
        return Variant::query()
            ->when($filters['q'] ?? null, fn (Builder $q, string $search) => $q->where(fn (Builder $w) => $w
                ->where('sku', 'like', "%{$search}%")
                ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', "%{$search}%"))))
            ->when($filters['category_id'] ?? null, fn (Builder $q, $id) => $q->whereHas('product', fn (Builder $p) => $p->where('category_id', $id)))
            ->when(($filters['low_stock'] ?? null) === '1', fn (Builder $q) => $q->where('qty_sellable', '<=', config('api.shop.low_stock_threshold')));
    }

    public function inventory(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->filtered($filters)
            ->with(CatalogRepository::VARIANT_WITH)
            ->orderBy('qty_sellable')
            ->orderBy('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    /** Σ (sellable + defective) × average cost, over the same filter. */
    public function valueUsd(array $filters): string
    {
        $value = $this->filtered($filters)->sum(DB::raw('(qty_sellable + qty_defective) * avg_cost_usd'));

        return bcadd((string) $value, '0', 2);
    }

    public function defective(int $perPage, int $page): LengthAwarePaginator
    {
        return Variant::query()->with(CatalogRepository::VARIANT_WITH)->where('qty_defective', '>', 0)->orderBy('id')->paginate(perPage: $perPage, page: $page);
    }

    /** @param  array{variant_id?: ?int, type?: ?string, from?: ?string, to?: ?string}  $filters */
    public function movements(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return StockMovement::query()
            ->with(['variant.product:id,name', 'creator:id,name'])
            ->when($filters['variant_id'] ?? null, fn (Builder $q, $id) => $q->where('variant_id', $id))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->whereDate('created_at', '<=', $to))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    // ---- Stocktakes ---------------------------------------------------------

    public function stocktakes(?string $status, int $perPage, int $page): LengthAwarePaginator
    {
        return Stocktake::query()
            ->withCount('lines')
            ->when($status, fn (Builder $q, string $status) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findStocktakeOrFail(int $id, bool $withLines = false): Stocktake
    {
        return Stocktake::query()
            ->withCount('lines')
            ->when($withLines, fn (Builder $q) => $q->with(['lines' => fn ($l) => $l->orderBy('id'), 'lines.variant.product:id,name']))
            ->findOrFail($id);
    }

    public function hasOpenStocktake(): bool
    {
        return Stocktake::query()->where('status', 'open')->exists();
    }

    public function findLineOrFail(Stocktake $stocktake, int $variantId): StocktakeLine
    {
        return StocktakeLine::query()->with('variant.product:id,name')->where('stocktake_id', $stocktake->id)->where('variant_id', $variantId)->firstOrFail();
    }
}
