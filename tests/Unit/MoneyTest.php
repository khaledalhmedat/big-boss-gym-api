<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    #[Test]
    public function rounds_half_away_from_zero(): void
    {
        $this->assertSame('1.01', Money::round('1.005'));
        $this->assertSame('1.00', Money::round('1.0049'));
        $this->assertSame('-1.01', Money::round('-1.005'));
        $this->assertSame('2.5000', Money::round('2.49995', 4));
    }

    #[Test]
    public function converts_with_a_rate_in_syp_per_usd(): void
    {
        $this->assertSame('1300000.00', Money::convert('100', 'USD', 'SYP', '13000'));
        $this->assertSame('7.69', Money::convert('100000', 'SYP', 'USD', '13000')); // 7.6923…
        $this->assertSame('0.0769', Money::convert('1000', 'SYP', 'USD', '13000', 4));
        $this->assertSame('12.50', Money::convert('12.5', 'USD', 'USD', '13000'));
    }

    #[Test]
    public function multiplies_and_rounds(): void
    {
        $this->assertSame('33.35', Money::mul('3', '11.115')); // 33.345 rounds half up
        $this->assertSame('125000.00', Money::of('125000'));
    }
}
