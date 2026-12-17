<?php

namespace App\Support\Idempotency;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $key
 * @property string $method
 * @property string $path
 * @property string $request_hash
 * @property int $status_code
 * @property string $response_body
 */
class IdempotencyKey extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
        ];
    }

    /** Stored responses are kept for the configured window, then pruned by `model:prune`. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subHours((int) config('api.idempotency.ttl_hours', 24)));
    }
}
