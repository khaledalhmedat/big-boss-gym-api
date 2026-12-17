<?php

namespace Tests\Unit;

use App\Support\Phone\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public static function phones(): array
    {
        return [
            'plain' => ['0944123456', '0944123456'],
            'spaces and dashes' => [' 0944 123-456 ', '0944123456'],
            'parentheses' => ['(0944) 123.456', '0944123456'],
            'arabic-indic digits' => ['٠٩٤٤١٢٣٤٥٦', '0944123456'],
            'persian digits' => ['۰۹۴۴۱۲۳۴۵۶', '0944123456'],
            'international with +' => ['+963 944 123 456', '+963944123456'],
            'international with 00' => ['00963944123456', '+963944123456'],
        ];
    }

    #[Test]
    #[DataProvider('phones')]
    public function it_normalizes(string $input, string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
        $this->assertMatchesRegularExpression(PhoneNumber::PATTERN, $expected);
    }

    #[Test]
    public function non_strings_are_left_for_validation(): void
    {
        $this->assertNull(PhoneNumber::normalize(null));
        $this->assertSame(['x'], PhoneNumber::normalize(['x']));
    }
}
