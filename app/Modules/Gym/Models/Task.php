<?php

namespace App\Modules\Gym\Models;

use App\Modules\Core\Models\User;
use App\Modules\Gym\Enums\TaskPriority;
use App\Modules\Gym\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $title
 * @property string|null $description
 * @property int $assignee_id
 * @property Carbon|null $due_date
 * @property TaskPriority $priority
 * @property TaskStatus $status
 * @property int|null $member_id
 */
class Task extends Model
{
    protected $fillable = ['title', 'description', 'assignee_id', 'due_date', 'priority', 'status', 'member_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'priority' => TaskPriority::class,
            'status' => TaskStatus::class,
        ];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
