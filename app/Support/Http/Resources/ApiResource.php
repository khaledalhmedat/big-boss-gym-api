<?php

namespace App\Support\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base resource for every API object: single items are wrapped in { data: {...} }
 * and paginated lists use the contract's meta shape (see ApiResourceCollection).
 */
abstract class ApiResource extends JsonResource
{
    protected static function newCollection($resource)
    {
        return new ApiResourceCollection($resource, static::class);
    }

    /** Dates are serialized as YYYY-MM-DD. */
    protected function date(?\DateTimeInterface $value): ?string
    {
        return $value?->format('Y-m-d');
    }

    /** Timestamps are serialized as ISO 8601 in UTC. */
    protected function datetime(?\DateTimeInterface $value): ?string
    {
        return $value === null
            ? null
            : CarbonImmutable::instance($value)->utc()->toIso8601ZuluString();
    }
}
