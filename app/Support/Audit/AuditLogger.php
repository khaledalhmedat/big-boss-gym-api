<?php

namespace App\Support\Audit;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes audit_logs rows. Injected into services; the actor defaults to the
 * authenticated user but can be passed explicitly (e.g. during login, before auth).
 */
class AuditLogger
{
    /** @param  array<string, mixed>  $detail */
    public function log(string $action, ?Model $subject = null, array $detail = [], ?User $actor = null, ?string $ref = null): AuditLog
    {
        $actor ??= auth()->user();

        return AuditLog::create([
            'user_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'ref' => $ref,
            'detail' => $detail === [] ? null : $detail,
            'ip' => request()->ip(),
        ]);
    }
}
