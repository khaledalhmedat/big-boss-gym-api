<?php

namespace App\Modules\Gym\Models;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money received for a subscription. Rows are never updated or deleted.
 *
 * @property int $id
 * @property string $no e.g. "PAY-000012"
 * @property string $service what was paid for (the plan name)
 * @property string $total subscription price at that moment
 * @property string $amount this payment
 * @property string $remaining left to pay after this payment
 * @property PaymentMethod $method
 * @property Carbon $paid_on
 */
class Payment extends Model
{
    protected $fillable = [
        'subscription_id', 'member_id', 'service', 'total', 'amount', 'remaining',
        'method', 'paid_on', 'processed_by', 'status',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'amount' => 'decimal:2',
            'remaining' => 'decimal:2',
            'method' => PaymentMethod::class,
            'paid_on' => 'date',
        ];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
