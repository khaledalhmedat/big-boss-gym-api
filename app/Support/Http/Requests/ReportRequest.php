<?php

namespace App\Support\Http\Requests;

use App\Support\Time\GymClock;
use Carbon\CarbonImmutable;

/**
 * Base for the report endpoints (F17): from / to (gym dates) and format=json|csv.
 * Subclasses add their own filters with extraRules().
 */
class ReportRequest extends ApiFormRequest
{
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => ['nullable', 'in:json,csv'],
        ] + $this->extraRules();
    }

    protected function extraRules(): array
    {
        return [];
    }

    public function wantsCsv(): bool
    {
        return $this->validated('format') === 'csv';
    }

    /** from, or the first day of the month of to (by default the current gym month). */
    public function from(): string
    {
        return $this->validated('from') ?? CarbonImmutable::parse($this->to())->startOfMonth()->toDateString();
    }

    /** to, or today (gym time). */
    public function to(): string
    {
        return $this->validated('to') ?? GymClock::today();
    }
}
