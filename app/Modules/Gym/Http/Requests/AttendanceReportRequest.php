<?php

namespace App\Modules\Gym\Http\Requests;

use App\Support\Http\Requests\ReportRequest;

/** GET /reports/attendance */
class AttendanceReportRequest extends ReportRequest
{
    protected function extraRules(): array
    {
        return ['player_id' => ['nullable', 'integer', 'min:1']];
    }
}
