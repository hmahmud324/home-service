<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_to_minor_parses_decimal_strings(): void
    {
        $this->assertSame(123450, Money::toMinor('1234.5'));
        $this->assertSame(5, Money::toMinor('0.05'));
        $this->assertSame(1000, Money::toMinor('10'));
        $this->assertSame(-125, Money::toMinor('-1.25'));
        $this->assertSame(0, Money::toMinor(null));
    }

    public function test_to_minor_rejects_garbage_and_extra_precision(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::toMinor('1.234');
    }

    public function test_to_minor_rejects_non_numbers(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::toMinor('abc');
    }

    public function test_from_minor_formats_two_decimals(): void
    {
        $this->assertSame('1234.50', Money::fromMinor(123450));
        $this->assertSame('0.05', Money::fromMinor(5));
        $this->assertSame('0.00', Money::fromMinor(0));
        $this->assertSame('-1.25', Money::fromMinor(-125));
    }

    public function test_percent_of_rounds_half_up(): void
    {
        $this->assertSame(10000, Money::percentOf(100000, '10.00'));
        $this->assertSame(101, Money::percentOf(1005, '10.00'));   // 100.5 -> 101
        $this->assertSame(124, Money::percentOf(990, '12.50'));    // 123.75 -> 124
    }
}
