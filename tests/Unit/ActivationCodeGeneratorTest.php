<?php

namespace Tests\Unit;

use App\Modules\Core\Services\RandomActivationCodeGenerator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ActivationCodeGeneratorTest extends TestCase
{
    #[Test]
    public function codes_are_8_chars_without_ambiguous_characters(): void
    {
        $generator = new RandomActivationCodeGenerator(8);

        for ($i = 0; $i < 500; $i++) {
            $code = $generator->generate();

            $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $code);
            $this->assertDoesNotMatchRegularExpression('/[OI01]/', $code);
        }
    }

    #[Test]
    public function codes_are_random(): void
    {
        $generator = new RandomActivationCodeGenerator(8);
        $codes = array_map(fn () => $generator->generate(), range(1, 200));

        $this->assertCount(200, array_unique($codes));
    }
}
