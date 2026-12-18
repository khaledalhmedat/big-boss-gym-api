<?php

namespace App\Modules\Gym\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $specialty
 * @property string|null $bio
 */
class CoachProfile extends Model
{
    protected $fillable = ['specialty', 'bio'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
