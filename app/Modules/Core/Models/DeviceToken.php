<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Enums\DevicePlatform;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * FCM registration token of one installed app.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token
 * @property DevicePlatform $platform
 * @property Carbon|null $last_seen_at
 */
class DeviceToken extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'platform' => DevicePlatform::class,
            'last_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
