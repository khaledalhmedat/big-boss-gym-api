<?php

namespace App\Modules\Gym\Http\Requests;

use App\Modules\Gym\Enums\SubscriptionStatus;
use App\Support\Http\Requests\ReportRequest;
use Illuminate\Validation\Rule;

/** GET /reports/subscriptions — from / to filter the start date. */
class SubscriptionReportRequest extends ReportRequest
{
    protected function extraRules(): array
    {
        return ['status' => ['nullable', Rule::enum(SubscriptionStatus::class)]];
    }
}
