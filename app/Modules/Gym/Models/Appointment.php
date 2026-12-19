<?php

namespace App\Modules\Gym\Models;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Enums\AppointmentStatus;
use App\Modules\Gym\Enums\AppointmentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $member_id
 * @property int $trainer_id
 * @property Carbon $date
 * @property string $time
 * @property AppointmentType $type
 * @property AppointmentStatus $status
 * @property string|null $notes
 */
class Appointment extends Model
{
    protected $fillable = ['member_id', 'trainer_id', 'date', 'time', 'type', 'status', 'notes', 'created_by'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'type' => AppointmentType::class,
            'status' => AppointmentStatus::class,
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainer_id');
    }
}
