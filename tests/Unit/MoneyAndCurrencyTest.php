<?php

namespace Tests\Unit;

use App\Support\Money;
use Tests\TestCase;

class MoneyAndCurrencyTest extends TestCase
{
    public function test_integer_money_formatting_and_parsing(): void
    {
        $this->assertSame('₦1,500.00', Money::format(1500_00));
        $this->assertSame('-₦2.50', Money::format(-250));
        $this->assertSame('₦0.05', Money::format(5));
        $this->assertSame(150050, Money::parse('1500.50'));
        $this->assertSame(-250, Money::parse('-2.50'));
        $this->assertSame(150000, Money::parse('1,500'));
    }

    public function test_percent_and_inclusive_tax_use_integer_rounding_half_up(): void
    {
        $this->assertSame(750, Money::percent(100_00, 750));
        // ₦100.00 inclusive at 7.5% contains ₦6.98 tax (10000 - round(10000*10000/10750)=10000-9302=698)
        $this->assertSame(698, Money::taxInclusivePortion(100_00, 750));
        $this->assertSame(0, Money::taxInclusivePortion(100_00, 0));
        $this->assertSame(3, Money::divRound(5, 2)); // 2.5 rounds half-up
        $this->assertSame(-3, Money::divRound(-5, 2));
    }
}
