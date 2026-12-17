<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\ActivationCode;
use RuntimeException;

/**
 * Internal signal: the code did not match. Thrown inside the activation transaction
 * so it rolls back, then recorded by ActivationCodeService::recordFailure() outside it.
 * Never reaches the HTTP layer.
 */
final class InvalidActivationAttempt extends RuntimeException
{
    public function __construct(public readonly ActivationCode $activationCode)
    {
        parent::__construct('Invalid activation code attempt.');
    }
}
