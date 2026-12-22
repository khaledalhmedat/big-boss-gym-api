<?php

namespace App\Modules\Shop\Http\Requests;

use App\Support\Http\Requests\ReportRequest;

/** GET /shop/reports/top-products — limit defaults to 10. */
class TopProductsReportRequest extends ReportRequest
{
    protected function extraRules(): array
    {
        return ['limit' => ['nullable', 'integer', 'min:1', 'max:100']];
    }

    public function limit(): int
    {
        return (int) ($this->validated('limit') ?? 10);
    }
}
