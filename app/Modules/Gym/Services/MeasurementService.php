<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Models\Measurement;
use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Repositories\MeasurementRepository;
use Illuminate\Support\Collection;

/** F07 — body measurements and the change since the previous one. */
class MeasurementService
{
    public function __construct(private readonly MeasurementRepository $measurements) {}

    public function create(Member $player, array $data): Measurement
    {
        $values = ['member_id' => $player->id, 'date' => $data['date'], 'notes' => $data['notes'] ?? null, 'recorded_by' => auth()->id()];

        foreach (Measurement::FIELDS as $field) {
            $values[$field] = $data[$field] ?? null;
        }

        return $this->measurements->create($values);
    }

    /**
     * Latest minus the one before, per field: { weight: -1.5, ... }. A field is null when
     * either measurement lacks it; the whole result is null with fewer than two measurements.
     *
     * @param  Collection<int, Measurement>  $newestFirst
     * @return array<string, float|null>|null
     */
    public function latestDelta(Collection $newestFirst): ?array
    {
        if ($newestFirst->count() < 2) {
            return null;
        }

        [$latest, $previous] = [$newestFirst[0], $newestFirst[1]];
        $delta = [];

        foreach (Measurement::FIELDS as $field) {
            $delta[$field] = $latest->{$field} === null || $previous->{$field} === null
                ? null
                : (float) bcsub($latest->{$field}, $previous->{$field}, 2);
        }

        return $delta;
    }
}
