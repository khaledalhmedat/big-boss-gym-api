<?php

namespace App\Modules\Core\DTOs;

final readonly class RegisterData
{
    public function __construct(
        public string $name,
        public string $phone,
        public string $password,
        public string $deviceName,
    ) {}
}
