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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** The newest subscription (latest end_date), shown in the players list. */
    public function currentSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->ofMany(['end_date' => 'max', 'id' => 'max']);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function measurements(): HasMany
    {
        return $this->hasMany(Measurement::class);
    }

    public function latestMeasurement(): HasOne
    {
        return $this->hasOne(Measurement::class)->ofMany(['date' => 'max', 'id' => 'max']);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ProgressPhoto::class);
    }

    public function trainingAssignments(): HasMany
    {
        return $this->hasMany(MemberTrainingProgram::class);
    }

    public function workoutSessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class);
    }

    public function nutritionAssignments(): HasMany
    {
        return $this->hasMany(MemberNutritionPlan::class);
    }

    /** The active nutrition plan assignment, if any. */
    public function currentNutrition(): HasOne
    {
        return $this->hasOne(MemberNutritionPlan::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('active', true));
    }

    public function programRequests(): HasMany
    {
        return $this->hasMany(ProgramRequest::class);
    }
}
