<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleCurrencyEnum;
use Tests\Examples\TestExampleMoney;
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

    public function testComparesAmountsBeyondTheIntRange(): void
    {
        // the cents differ by one, but they are equal as floats
        $this->assertTrue(Money::USD('99999999999999999.99')->lessThan(Money::USD('100000000000000000.00')));
        $this->assertSame(1, Money::USD('100000000000000000.00')->compare(Money::USD('99999999999999999.99')));
    }

    public function testIsSameCurrencyWithoutArguments(): void
    {
        $this->assertTrue(Money::EUR(1)->isSameCurrency());
    }

    /**
     * @param list<non-empty-string> $currencies
     */
    #[TestWith([['EUR'], true], 'one amount in the same currency')]
    #[TestWith([['USD'], false], 'one amount in another currency')]
    #[TestWith([['EUR', 'EUR', 'EUR'], true], 'more amounts in the same currency')]
    #[TestWith([['EUR', 'USD', 'EUR'], false], 'more amounts with one in another currency')]
    #[TestWith([['eur'], true], 'lowercase currency code')]
    public function testIsSameCurrency(array $currencies, bool $expected): void
    {
        $money = array_map(static fn (string $currency): Money => Money::fromDecimal('1', $currency), $currencies);

        $this->assertSame($expected, Money::EUR(1)->isSameCurrency(...$money));
    }

    public function testIsSameCurrencyForACurrencyFromAnEnum(): void
    {
        $this->assertTrue(Money::EUR(1)->isSameCurrency(Money::fromDecimal('1', TestExampleCurrencyEnum::EUR)));
        $this->assertFalse(Money::EUR(1)->isSameCurrency(Money::fromDecimal('1', TestExampleCurrencyEnum::USD)));
    }

    #[TestWith(['10', '10'], 'equal amounts')]
    #[TestWith(['0', '0'], 'zero amounts')]
    #[TestWith(['10', '20'], 'different amounts')]
    public function testDoesNotEqualAnAmountInAnotherCurrency(string $eur, string $usd): void
    {
        $this->assertFalse(Money::EUR($eur)->equals(Money::USD($usd)));
        $this->assertFalse(Money::USD($usd)->equals(Money::EUR($eur)));
    }

    public function testEqualsAnAmountInTheSameCurrencyFromAnEnumOrAnotherClass(): void
    {
        $this->assertTrue(Money::EUR('10')->equals(Money::fromDecimal('10', TestExampleCurrencyEnum::EUR)));
        $this->assertTrue(Money::EUR('10')->equals(TestExampleMoney::EUR('10')));
        $this->assertTrue(TestExampleMoney::EUR('10')->equals(Money::EUR('10.00')));
    }
}
