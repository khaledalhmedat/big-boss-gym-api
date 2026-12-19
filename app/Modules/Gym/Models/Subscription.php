<?php

namespace App\Modules\Gym\Models;

use App\Modules\Gym\Enums\SubscriptionStatus;
use App\Support\Time\GymClock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $member_id
 * @property int $plan_id
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property string $price decimal as string
 * @property string $paid decimal as string
 * @property SubscriptionStatus $status
 */
class Subscription extends Model
{
    protected $fillable = ['member_id', 'plan_id', 'start_date', 'end_date', 'price', 'paid', 'status', 'created_by'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'price' => 'decimal:2',
            'paid' => 'decimal:2',
            'status' => SubscriptionStatus::class,
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function remaining(): string
    {
        return bcsub($this->price, $this->paid, 2);
    }

    /** Days until end_date (0 once it has passed). */
    public function daysLeft(): int
    {
        $today = Carbon::parse(GymClock::today());

        return max(0, (int) $today->diffInDays($this->end_date, false));
    }

    /**
     * The rule from the spec: expired after end_date, otherwise active when fully paid,
     * otherwise pending_payment.
     */
    public function computeStatus(): SubscriptionStatus
    {
        if ($this->end_date->toDateString() < GymClock::today()) {
            return SubscriptionStatus::Expired;
        }

        return bccomp($this->paid, $this->price, 2) >= 0
            ? SubscriptionStatus::Active
            : SubscriptionStatus::PendingPayment;
    }
}
