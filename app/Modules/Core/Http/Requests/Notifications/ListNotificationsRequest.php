<?php

namespace App\Modules\Core\Http\Requests\Notifications;

use App\Support\Http\Requests\ApiFormRequest;

/** GET /notifications?unread=true&page= */
class ListNotificationsRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'unread' => ['nullable', 'in:true,false,1,0'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function unreadOnly(): bool
    {
        return in_array($this->query('unread'), ['true', '1'], true);
    }
}
