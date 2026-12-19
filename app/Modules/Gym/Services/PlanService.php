<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Models\Plan;
use App\Modules\Gym\Repositories\PlanRepository;
use App\Support\Audit\AuditLogger;
use App\Support\Money;

/** F04 — subscription plans (admin). Changing a price does not touch existing subscriptions. */
class PlanService
{
    public function __construct(
        private readonly PlanRepository $plans,
        private readonly AuditLogger $audit,
    ) {}

    public function create(array $data): Plan
    {
        $plan = $this->plans->create($this->prepare($data));
        $this->audit->log('plan.created', $plan);

        return $plan;
    }

    public function update(Plan $plan, array $data): Plan
    {
        $plan = $this->plans->update($plan, $this->prepare($data));
        $this->audit->log('plan.updated', $plan);

        return $plan;
    }

    private function prepare(array $data): array
    {
        return [
            'name' => $data['name'],
            'months' => (int) $data['months'],
            'price' => Money::of($data['price']),
            'active' => (bool) ($data['active'] ?? true),
        ];
    }
}
