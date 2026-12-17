<?php

namespace App\Modules\Core\DTOs;

final readonly class ActivateAccountData
{
    public function __construct(
        public string $phone,
        public string $code,
        public string $password,
        public string $deviceName,
    ) {}
}
