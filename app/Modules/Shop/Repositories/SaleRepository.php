<?php

namespace App\Modules\Shop\Repositories;

use App\Modules\Shop\Models\Sale;
use App\Modules\Shop\Models\SaleReturn;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class SaleRepository
{
    private const WITH = ['cashier:id,name', 'lines.variant.product:id,name', 'returns.sale:id,no', 'returns.lines.variant.product:id,name'];

    /** @param  array{q?: ?string, status?: ?string, from?: ?string, to?: ?string}  $filters */
    public function sales(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return Sale::query()
            ->with('cashier:id,name')
            ->when($filters['q'] ?? null, fn (Builder $q, string $no) => $q->where('no', 'like', "%{$no}%"))
            ->when($filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($filters['from'] ?? null, fn (Builder $q, string $d) => $q->whereDate('sold_at', '>=', $d))
            ->when($filters['to'] ?? null, fn (Builder $q, string $d) => $q->whereDate('sold_at', '<=', $d))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function findOrFail(int $id, bool $lock = false): Sale
    {
        return Sale::query()->with(self::WITH)->when($lock, fn (Builder $q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function returns(?string $from, ?string $to, int $perPage, int $page): LengthAwarePaginator
    {
        return SaleReturn::query()
            ->with(['sale:id,no', 'lines.variant.product:id,name'])
            ->when($from, fn (Builder $q, string $d) => $q->whereDate('created_at', '>=', $d))
            ->when($to, fn (Builder $q, string $d) => $q->whereDate('created_at', '<=', $d))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }
}
