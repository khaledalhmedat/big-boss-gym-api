<?php

namespace App\Modules\Core\DTOs;

use App\Modules\Core\Models\User;

/** A freshly authenticated user and the plain-text bearer token (shown once). */
final readonly class AuthResult
{
    public function __construct(
        public User $user,
        public string $token,
    ) {}
}
