<?php

namespace App\Modules\Core\DTOs;

final readonly class UpdateProfileData
{
    public function __construct(
        public string $name,
        public string $phone,
    ) {}
}
