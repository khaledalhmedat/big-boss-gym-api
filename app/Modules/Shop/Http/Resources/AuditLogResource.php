<?php

namespace App\Modules\Shop\Http\Resources;

use App\Support\Audit\AuditLog;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * One audit_logs row for GET /shop/audit.
 *
 * @mixin AuditLog
 */
class AuditLogResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null,
            'action' => $this->action,
            'ref' => $this->ref,
            'detail' => $this->detail ?? (object) [],
            'created_at' => $this->datetime($this->created_at),
        ];
    }
}
