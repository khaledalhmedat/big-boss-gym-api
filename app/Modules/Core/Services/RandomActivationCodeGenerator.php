<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Contracts\ActivationCodeGenerator;

/**
 * 8 characters from A–Z and 2–9, without the look-alikes O, I, 0 and 1
 * (32 symbols → 2^40 combinations), using a CSPRNG.
 */
final class RandomActivationCodeGenerator implements ActivationCodeGenerator
{
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly int $length = 8) {}

    public function generate(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $code = '';

        for ($i = 0; $i < $this->length; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }
}
