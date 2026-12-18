<?php

namespace App\Modules\Gym\Models;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Enums\MemberAccountStatus;
use App\Modules\Gym\Enums\MemberStatus;
use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A gym player.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $coach_id
 * @property string $name
 * @property string $phone
 * @property Carbon $join_date
 * @property MemberStatus $status
 * @property MemberAccountStatus $account_status
 */
#[UseFactory(MemberFactory::class)]
class Member extends Model
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'coach_id', 'name', 'phone', 'join_date', 'status', 'account_status'];

    protected function casts(): array
    {
        return [
            'join_date' => 'date',
            'status' => MemberStatus::class,
            'account_status' => MemberAccountStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coach(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coach_id');
    }
}
