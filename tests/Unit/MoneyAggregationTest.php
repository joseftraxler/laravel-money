<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Money;
use Tests\Examples\TestExampleMoney;
use Tests\TestCase;

final class MoneyAggregationTest extends TestCase
{
    public function testSumsAmounts(): void
    {
        $sum = Money::sum(Money::EUR('1.10'), Money::EUR('2.20'), Money::EUR('-0.30'));

        $this->assertSame('3.00', $sum->getDecimal());
        $this->assertSame(Currency::of('EUR'), $sum->getCurrency());
    }

    public function testSumsASingleAmount(): void
    {
        $this->assertSame('1.10', Money::sum(Money::EUR('1.10'))->getDecimal());
    }

    public function testSumsAListThatMayBeEmptyWithZero(): void
    {
        $this->assertSame('3.00', Money::zero('EUR')->add(...[Money::EUR('1'), Money::EUR('2')])->getDecimal());

        $sum = Money::zero(Currency::of('JPY'))->add(...[]);
        $this->assertSame('0', $sum->getDecimal());
        $this->assertSame(Currency::of('JPY'), $sum->getCurrency());
    }

    public function testSumsACollectionWithAnyKeys(): void
    {
        $prices = collect(['cents' => Money::EUR('1'), 'b' => Money::EUR('2')]);
        $this->assertSame('3.00', Money::zero('EUR')->add(...$prices)->getDecimal());
        $this->assertSame('-3.00', Money::zero('EUR')->subtract(...$prices)->getDecimal());

        $prices = collect([Money::EUR('1'), Money::EUR('5'), Money::EUR('2')])
            ->reject(static fn (Money $price): bool => $price->getDecimal() === '5.00');
        $this->assertSame('3.00', Money::zero('EUR')->add(...$prices)->getDecimal());
    }

    public function testThrowsWhenSummingAnAmountInAnotherCurrency(): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);

        Money::sum(Money::EUR('1'), Money::USD('1'));
    }

    public function testReturnsTheSmallestAndTheLargestAmount(): void
    {
        $amounts = [Money::EUR('2'), Money::EUR('-3'), Money::EUR('5'), Money::EUR('0')];

        $this->assertSame('-3.00', Money::min(...$amounts)->getDecimal());
        $this->assertSame('5.00', Money::max(...$amounts)->getDecimal());
    }

    public function testReturnsTheOnlyAmount(): void
    {
        $money = Money::EUR('1');

        $this->assertSame($money, Money::min($money));
        $this->assertSame($money, Money::max($money));
    }

    public function testReturnsTheFirstOfEqualAmounts(): void
    {
        $first = Money::EUR('1');
        $second = Money::EUR('1');

        $this->assertSame($first, Money::min($first, $second));
        $this->assertSame($first, Money::max($first, $second));
    }

    public function testClampsAtZero(): void
    {
        $this->assertSame('5.00', Money::max(Money::EUR('-5')->negative(), Money::zero('EUR'))->getDecimal());
        $this->assertSame('0.00', Money::max(Money::EUR('5')->negative(), Money::zero('EUR'))->getDecimal());
    }

    public function testThrowsWhenComparingAmountsInDifferentCurrencies(): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "EUR", "USD" given.');

        Money::min(Money::EUR('1'), Money::USD('1'));
    }

    public function testThrowsWhenTheLargestAmountIsSearchedInDifferentCurrencies(): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "EUR", "USD" given.');

        Money::max(Money::EUR('1'), Money::EUR('2'), Money::USD('1'));
    }

    public function testExpectsTheCurrencyOfTheFirstAmountInTheSum(): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "EUR", "USD" given.');

        Money::sum(Money::EUR('1'), Money::USD('1'));
    }

    public function testReturnsMoneyOfTheClassItIsCalledOn(): void
    {
        $sum = TestExampleMoney::sum(Money::EUR('1'), Money::EUR('2'));
        $this->assertInstanceOf(TestExampleMoney::class, $sum);
        $this->assertSame('3.00', $sum->getDecimal());

        $min = TestExampleMoney::min(Money::EUR('1'), Money::EUR('2'));
        $this->assertInstanceOf(TestExampleMoney::class, $min);
        $this->assertSame('1.00', $min->getDecimal());

        $max = TestExampleMoney::max(Money::EUR('1'), Money::EUR('2'));
        $this->assertInstanceOf(TestExampleMoney::class, $max);
        $this->assertSame('2.00', $max->getDecimal());
    }
}
