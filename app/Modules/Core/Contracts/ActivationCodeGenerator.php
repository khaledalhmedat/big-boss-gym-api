<?php

namespace App\Modules\Core\Contracts;

interface ActivationCodeGenerator
{
    public function generate(): string;
}
