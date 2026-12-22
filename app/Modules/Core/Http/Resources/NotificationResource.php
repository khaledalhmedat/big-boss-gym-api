<?php

namespace App\Modules\Core\Http\Resources;

use App\Modules\Core\Models\Notification;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin Notification */
class NotificationResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'data' => (object) ($this->data ?? []),
            'read_at' => $this->datetime($this->read_at),
            'created_at' => $this->datetime($this->created_at),
        ];
    }
}
