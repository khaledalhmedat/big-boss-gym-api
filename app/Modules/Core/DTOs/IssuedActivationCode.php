<?php

namespace App\Modules\Core\DTOs;

use Carbon\CarbonInterface;

/** The plain code exists only in this object: the database keeps its HMAC. */
final readonly class IssuedActivationCode
{
    public function __construct(
        public string $code,
        public CarbonInterface $expiresAt,
    ) {}
}
