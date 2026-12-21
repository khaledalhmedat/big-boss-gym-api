<?php

namespace App\Modules\Gym\Models;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Enums\ProgramRequestStatus;
use App\Modules\Gym\Enums\ProgramRequestType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $member_id
 * @property ProgramRequestType $type
 * @property string|null $goal
 * @property string|null $notes
 * @property ProgramRequestStatus $status
 * @property int|null $handled_by
 * @property string|null $reject_reason
 * @property Carbon|null $fulfilled_at
 * @property Carbon $created_at
 */
class ProgramRequest extends Model
{
    protected $fillable = ['member_id', 'type', 'goal', 'notes', 'status', 'handled_by', 'reject_reason', 'fulfilled_at'];

    protected function casts(): array
    {
        return [
            'type' => ProgramRequestType::class,
            'status' => ProgramRequestStatus::class,
            'fulfilled_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function isPending(): bool
    {
        return $this->status === ProgramRequestStatus::Pending;
    }
}
