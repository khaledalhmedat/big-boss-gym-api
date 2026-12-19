<?php

namespace App\Modules\Gym\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $member_id
 * @property Carbon $date
 * @property string $time HH:mm:ss
 */
class Attendance extends Model
{
    protected $fillable = ['member_id', 'date', 'time', 'recorded_by'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
