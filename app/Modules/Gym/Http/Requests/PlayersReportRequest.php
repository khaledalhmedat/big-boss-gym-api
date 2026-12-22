<?php

namespace App\Modules\Gym\Http\Requests;

use App\Support\Http\Requests\ReportRequest;

/** GET /reports/players — status of the newest subscription, or none. */
class PlayersReportRequest extends ReportRequest
{
    protected function extraRules(): array
    {
        return [
            'status' => ['nullable', 'in:active,expired,pending_payment,none'],
            'plan_id' => ['nullable', 'integer', 'min:1'],
            'coach_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
