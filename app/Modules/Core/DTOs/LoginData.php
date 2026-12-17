<?php

namespace App\Modules\Core\DTOs;

final readonly class LoginData
{
    public function __construct(
        public string $phone,
        public string $password,
        public string $deviceName,
    ) {}
}
