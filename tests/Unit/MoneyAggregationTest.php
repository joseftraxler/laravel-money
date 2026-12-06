<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\TestWith;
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

    public function testAveragesAmounts(): void
    {
        $avg = Money::avg(Money::EUR('1.10'), Money::EUR('2.20'), Money::EUR('-0.30'));

        $this->assertSame('1.00', $avg->getDecimal());
        $this->assertSame(Currency::of('EUR'), $avg->getCurrency());
    }

    public function testAveragesASingleAmount(): void
    {
        $money = Money::EUR('1.10');

        $this->assertSame('1.10', Money::avg($money)->getDecimal());
        $this->assertTrue(Money::avg($money)->equals($money));
    }

    /**
     * @param list<numeric-string> $amounts
     */
    #[TestWith([['0.01', '0.02'], '0.02'], 'half rounded up')]
    #[TestWith([['-0.01', '-0.02'], '-0.02'], 'negative half rounded away from zero')]
    #[TestWith([['0.01', '0.01', '0.02'], '0.01'], 'a third rounded down')]
    #[TestWith([['0.01', '0.02', '0.02'], '0.02'], 'two thirds rounded up')]
    #[TestWith([['-0.01', '-0.02', '-0.02'], '-0.02'], 'negative two thirds rounded away from zero')]
    #[TestWith([['10.00', '0.00', '0.00'], '3.33'], 'a periodic quotient')]
    #[TestWith([['1.00', '-1.00'], '0.00'], 'opposite amounts')]
    public function testRoundsTheAverageHalfUp(array $amounts, string $expected): void
    {
        $this->assertSame($expected, Money::avg(...array_map(static fn (string $amount): Money => Money::EUR($amount), $amounts))->getDecimal());
    }

    /**
     * @param list<numeric-string> $amounts
     */
    #[TestWith(['JPY', ['1', '2'], '2'])]
    #[TestWith(['JPY', ['1', '1', '2'], '1'])]
    #[TestWith(['BHD', ['0.001', '0.002'], '0.002'])]
    #[TestWith(['BHD', ['-0.001', '-0.002', '-0.002'], '-0.002'])]
    public function testAveragesInThePrecisionOfTheCurrency(string $currency, array $amounts, string $expected): void
    {
        $avg = Money::avg(...array_map(static fn (string $amount): Money => Money::fromDecimal($amount, $currency), $amounts));

        $this->assertSame($expected, $avg->getDecimal());
        $this->assertSame(Currency::of($currency), $avg->getCurrency());
    }

    public function testAveragesAmountsBeyondTheIntegerRange(): void
    {
        $amounts = [Money::fromCents('99999999999999999999999', 'EUR'), Money::fromCents('99999999999999999999998', 'EUR')];

        $this->assertSame('99999999999999999999999', Money::avg(...$amounts)->getCents());
    }

    public function testAveragesAsTheSumDividedByTheNumberOfAmounts(): void
    {
        $amounts = [Money::EUR('0.01'), Money::EUR('0.02')];

        $this->assertSame('0.01', Money::sum(...$amounts)->divide(count($amounts), RoundMode::HalfDown)->getDecimal());
        $this->assertTrue(Money::avg(...$amounts)->equals(Money::sum(...$amounts)->divide(count($amounts))));
    }

    public function testThrowsWhenAveragingAnAmountInAnotherCurrency(): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "EUR", "USD" given.');

        Money::avg(Money::EUR('1'), Money::EUR('2'), Money::USD('1'));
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

        $avg = TestExampleMoney::avg(Money::EUR('1'), Money::EUR('2'));
        $this->assertInstanceOf(TestExampleMoney::class, $avg);
        $this->assertSame('1.50', $avg->getDecimal());

        $avg = TestExampleMoney::avg(Money::EUR('1'));
        $this->assertInstanceOf(TestExampleMoney::class, $avg);
        $this->assertSame('1.00', $avg->getDecimal());
    }
}
