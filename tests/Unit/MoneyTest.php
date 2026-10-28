<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_money_uses_integer_minor_units(): void
    {
        $this->assertSame('18.00', Money::percent('100.00', '18'));
        $this->assertSame('236.00', Money::add(Money::mul('2', '100'), Money::percent('200.00', '18')));
        $this->assertSame(1, Money::cmp('10.01', '10.00'));
        $this->assertSame('-0.01', Money::sub('1.00', '1.01'));
    }
}
