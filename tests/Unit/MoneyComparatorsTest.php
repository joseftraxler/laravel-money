<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Money;
use Tests\TestCase;

final class MoneyComparatorsTest extends TestCase
{
    public function testComparesEqualAmounts(): void
    {
        $this->assertTrue(Money::EUR(1)->equals(Money::EUR(1)));
        $this->assertTrue(Money::EUR(1)->greaterThanOrEqual(Money::EUR(1)));
        $this->assertTrue(Money::EUR(1)->lessThanOrEqual(Money::EUR(1)));
        $this->assertFalse(Money::EUR(1)->greaterThan(Money::EUR(1)));
        $this->assertFalse(Money::EUR(1)->lessThan(Money::EUR(1)));
        $this->assertSame(0, Money::EUR(1)->compare(Money::EUR(1)));
    }

    public function testComparesGreaterAmount(): void
    {
        $this->assertFalse(Money::EUR(2)->equals(Money::EUR(1)));
        $this->assertTrue(Money::EUR(2)->greaterThan(Money::EUR(1)));
        $this->assertTrue(Money::EUR(2)->greaterThanOrEqual(Money::EUR(1)));
        $this->assertFalse(Money::EUR(2)->lessThan(Money::EUR(1)));
        $this->assertFalse(Money::EUR(2)->lessThanOrEqual(Money::EUR(1)));
        $this->assertSame(1, Money::EUR(2)->compare(Money::EUR(1)));
    }

    public function testComparesLesserAmount(): void
    {
        $this->assertTrue(Money::EUR(1)->lessThan(Money::EUR(2)));
        $this->assertTrue(Money::EUR(1)->lessThanOrEqual(Money::EUR(2)));
        $this->assertFalse(Money::EUR(1)->greaterThan(Money::EUR(2)));
        $this->assertFalse(Money::EUR(1)->greaterThanOrEqual(Money::EUR(2)));
        $this->assertSame(-1, Money::EUR(1)->compare(Money::EUR(2)));
    }
}
