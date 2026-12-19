<?php

namespace App\Modules\Gym\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $member_id
 * @property Carbon $date
 * @property string|null $weight kg
 * @property string|null $height cm
 * @property string|null $body_fat %
 * @property string|null $waist cm
 * @property string|null $chest cm
 * @property string|null $arm cm
 * @property string|null $thigh cm
 * @property string|null $notes
 */
class Measurement extends Model
{
    /** The measured values, in the order the app shows them. */
    public const FIELDS = ['weight', 'height', 'body_fat', 'waist', 'chest', 'arm', 'thigh'];

    protected $fillable = ['member_id', 'date', 'weight', 'height', 'body_fat', 'waist', 'chest', 'arm', 'thigh', 'notes', 'recorded_by'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** A value as a JSON number (82.5), or null. */
    public function number(string $field): ?float
    {
        return $this->{$field} === null ? null : (float) $this->{$field};
    }
}
