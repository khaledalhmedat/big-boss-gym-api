<?php

namespace App\Modules\Gym\Repositories;

use App\Modules\Gym\Models\Payment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class PaymentRepository
{
    private function payments(): Builder
    {
        return Payment::query()->with(['member:id,name', 'processedBy:id,name']);
    }

    /** @param  array{q?: ?string, from?: ?string, to?: ?string, method?: ?string, player_id?: ?int}  $filters */
    public function paginate(array $filters, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->payments()
            ->when($filters['q'] ?? null, fn (Builder $q, string $search) => $q->where(fn (Builder $w) => $w
                ->where('no', 'like', "%{$search}%")
                ->orWhereHas('member', fn (Builder $m) => $m
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%"))))
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->whereDate('paid_on', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->whereDate('paid_on', '<=', $to))
            ->when($filters['method'] ?? null, fn (Builder $q, string $method) => $q->where('method', $method))
            ->when($filters['player_id'] ?? null, fn (Builder $q, int $id) => $q->where('member_id', $id))
            ->orderByDesc('id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function create(array $data): Payment
    {
        $payment = Payment::query()->create($data);

        // Readable receipt number from the id: PAY-000001.
        $payment->no = sprintf('PAY-%06d', $payment->id);
        $payment->save();

        return $payment->load(['member:id,name', 'processedBy:id,name']);
    }
}
