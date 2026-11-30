<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroDivisorException;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleMoney;
use Tests\TestCase;

final class MoneyOperationsTest extends TestCase
{
    public function testAddsTwoMoneyAmounts(): void
    {
        $this->assertSame('5.00', Money::USD(2)->add(Money::USD(3))->getDecimal());
    }

    public function testSubtractsTwoMoneyAmounts(): void
    {
        $this->assertSame('4.00', Money::USD(6)->subtract(Money::USD(2))->getDecimal());
    }

    public function testMultipliesMoneyAmountByANumber(): void
    {
        $this->assertSame('6.00', Money::USD(2)->multiply(3)->getDecimal());
    }

    public function testDividesMoneyAmountByANumber(): void
    {
        $this->assertSame('3.00', Money::USD(6)->divide(2)->getDecimal());
    }

    public function testRoundsResultsWithMoreDecimalPlacesThanThePrecision(): void
    {
        // intermediate results have 14 decimal places, which must not be rejected as digits beyond the precision
        $this->assertSame('0.33', Money::EUR('1')->divide(3)->getDecimal());
        $this->assertSame('-0.33', Money::EUR('-1')->divide(3)->getDecimal());
        $this->assertSame('0.01', Money::EUR('0.01')->multiply('0.5')->getDecimal());
        $this->assertSame('0.333', Money::BHD('1')->divide(3)->getDecimal());
        $this->assertSame('3', Money::JPY('10')->divide(3)->getDecimal());
        $this->assertSame(['0.34', '0.33', '0.33'], self::decimals(Money::EUR('1')->allocateTo(3)));
        $this->assertSame(['0.33', '0.67'], self::decimals(Money::EUR('1')->allocate('1.5', '3')));
        $this->assertSame('1.00', Money::EUR('0.99')->round()->getDecimal());
    }

    /**
     * @param int|numeric-string $divisor
     */
    #[TestWith([0])]
    #[TestWith(['0'])]
    #[TestWith(['0.00'])]
    #[TestWith(['-0'])]
    #[TestWith(['0.000000000000001'])]
    #[TestWith(['-0.000000000000009'])]
    public function testThrowsExceptionWhenDividingByZero(int|string $divisor): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot divide money by zero.');

        Money::USD(6)->divide($divisor);
    }

    #[TestWith(['2.5', '25.00'])]
    #[TestWith(['+2', '20.00'])]
    #[TestWith(['-2', '-20.00'])]
    #[TestWith(['.5', '5.00'])]
    #[TestWith(['2.', '20.00'])]
    public function testAcceptsNumbersInDecimalNotation(string $number, string $product): void
    {
        $this->assertSame($product, Money::USD(10)->multiply($number)->getDecimal());
        $this->assertSame('10.00', Money::USD(10)->multiply($number)->divide($number)->getDecimal());
    }

    #[TestWith(['1e2'], 'exponent')]
    #[TestWith(['2.5E-3'], 'exponent with a decimal point')]
    #[TestWith([' 2'], 'leading whitespace')]
    #[TestWith(['2 '], 'trailing whitespace')]
    #[TestWith(["2\n"], 'trailing newline')]
    #[TestWith([''], 'empty string')]
    #[TestWith(['-'], 'sign only')]
    #[TestWith(['0x1A'], 'hexadecimal')]
    #[TestWith(['1_000'], 'digit separator')]
    public function testRejectsAMultiplierNotInDecimalNotation(string $multiplier): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage("Multiplier must be an integer or a number in decimal notation, \"{$multiplier}\" given.");

        Money::USD(10)->multiply($multiplier);
    }

    #[TestWith(['1e2'], 'exponent')]
    #[TestWith(['0e0'], 'zero in exponent notation')]
    #[TestWith([' 2'], 'leading whitespace')]
    #[TestWith(["2\n"], 'trailing newline')]
    #[TestWith([''], 'empty string')]
    public function testRejectsADivisorNotInDecimalNotation(string $divisor): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage("Divisor must be an integer or a number in decimal notation, \"{$divisor}\" given.");

        Money::USD(10)->divide($divisor);
    }

    public function testDividesByTheSmallestNonZeroDivisor(): void
    {
        $this->assertSame('1000000000000.00', Money::USD('0.01')->divide('0.00000000000001')->getDecimal());
    }

    /**
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function dataThrowsDivisionByZeroExceptionsCatchableAsZeroDivisorAndInvalidArgumentProvider(): iterable
    {
        yield 'divide' => [static fn () => Money::USD('10')->divide(0)];
        yield 'mod' => [static fn () => Money::USD('10')->mod(Money::USD('0'))];
        yield 'ratioOf' => [static fn () => Money::USD('10')->ratioOf(Money::USD('0'))];
    }

    /**
     * @param \Closure(): mixed $operation
     */
    #[DataProvider('dataThrowsDivisionByZeroExceptionsCatchableAsZeroDivisorAndInvalidArgumentProvider')]
    public function testThrowsDivisionByZeroExceptionsCatchableAsZeroDivisorAndInvalidArgument(\Closure $operation): void
    {
        try {
            $operation();
        } catch (ZeroDivisorException $e) {
            $this->assertInstanceOf(\InvalidArgumentException::class, $e);
            return;
        }
        $this->fail('ZeroDivisorException was not thrown.');
    }

    /**
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function dataThrowsExceptionForDifferentCurrenciesProvider(): iterable
    {
        yield 'add' => [static fn () => Money::EUR('5')->add(Money::USD('10'))];
        yield 'subtract' => [static fn () => Money::EUR('10')->subtract(Money::USD('5'))];
        yield 'equals' => [static fn () => Money::EUR('10')->equals(Money::USD('10'))];
        yield 'compare' => [static fn () => Money::EUR('10')->compare(Money::USD('10'))];
        yield 'lessThan' => [static fn () => Money::EUR('10')->lessThan(Money::USD('10'))];
        yield 'lessThanOrEqual' => [static fn () => Money::EUR('10')->lessThanOrEqual(Money::USD('10'))];
        yield 'greaterThan' => [static fn () => Money::EUR('10')->greaterThan(Money::USD('10'))];
        yield 'greaterThanOrEqual' => [static fn () => Money::EUR('10')->greaterThanOrEqual(Money::USD('10'))];
        yield 'mod' => [static fn () => Money::USD('10')->mod(Money::EUR('3'))];
        yield 'ratioOf' => [static fn () => Money::USD('10')->ratioOf(Money::EUR('10'))];
    }

    /**
     * @param \Closure(): mixed $operation
     */
    #[DataProvider('dataThrowsExceptionForDifferentCurrenciesProvider')]
    public function testThrowsExceptionForDifferentCurrencies(\Closure $operation): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);

        $operation();
    }

    public function testReturnsTheAbsoluteValueOfAnAmount(): void
    {
        $this->assertSame('10.50', Money::USD('-10.50')->absolute()->getDecimal());
        $this->assertSame('10.50', Money::USD('10.50')->absolute()->getDecimal());
        $this->assertSame('0.00', Money::USD('0')->absolute()->getDecimal());
        $this->assertSame('USD', Money::USD('-10.50')->absolute()->getCurrency()->getCode());
    }

    public function testReturnsTheAmountWithTheOppositeSign(): void
    {
        $this->assertSame('-10.50', Money::USD('10.50')->negative()->getDecimal());
        $this->assertSame('10.50', Money::USD('-10.50')->negative()->getDecimal());
        $this->assertSame('0.00', Money::USD('0')->negative()->getDecimal());
        $this->assertFalse(Money::USD('0')->negative()->isNegative());
        $this->assertSame('100', Money::JPY('-100')->negative()->getDecimal());
    }

    public function testReturnsTheRemainderAfterDividingByAnotherAmount(): void
    {
        $this->assertSame('1.00', Money::USD('10')->mod(Money::USD('3'))->getDecimal());
        $this->assertSame('0.01', Money::USD('10.00')->mod(Money::USD('0.03'))->getDecimal());
        $this->assertSame('0.00', Money::USD('9')->mod(Money::USD('3'))->getDecimal());
        $this->assertSame('2.00', Money::USD('2')->mod(Money::USD('3'))->getDecimal());
        $this->assertSame('100', Money::JPY('1000')->mod(Money::JPY('300'))->getDecimal());
    }

    public function testKeepsTheSignOfTheDividendInTheRemainder(): void
    {
        $this->assertSame('-1.00', Money::USD('-10')->mod(Money::USD('3'))->getDecimal());
        $this->assertSame('1.00', Money::USD('10')->mod(Money::USD('-3'))->getDecimal());
    }

    public function testThrowsExceptionWhenModByZero(): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot calculate the remainder of money divided by a zero amount.');

        Money::USD('10')->mod(Money::USD('0'));
    }

    public function testReturnsTheRatioOfTwoAmounts(): void
    {
        $this->assertSame('0.25000000000000', Money::USD('25')->ratioOf(Money::USD('100')));
        $this->assertSame('0.33333333333333', Money::USD('1')->ratioOf(Money::USD('3')));
        $this->assertSame('4.00000000000000', Money::USD('100')->ratioOf(Money::USD('25')));
        $this->assertSame('-0.50000000000000', Money::USD('-5')->ratioOf(Money::USD('10')));
        $this->assertSame('0.00000000000000', Money::USD('0')->ratioOf(Money::USD('10')));
        $this->assertSame('-0.25000000000000', Money::USD('-1')->ratioOf(Money::USD('4')));
        $this->assertSame('-0.66666666666666', Money::USD('-2')->ratioOf(Money::USD('3')));
        $this->assertSame('-2.50000000000000', Money::USD('10')->ratioOf(Money::USD('-4')));
    }

    public function testThrowsExceptionWhenRatioOfZero(): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot calculate the ratio of money to a zero amount.');

        Money::USD('10')->ratioOf(Money::USD('0'));
    }

    /**
     * @return iterable<string, array{\Closure(TestExampleMoney): mixed}>
     */
    public static function dataReturnsMoneyOfTheSameClassAsTheOriginalProvider(): iterable
    {
        yield 'add' => [static fn (TestExampleMoney $money) => $money->add(Money::USD('1'))];
        yield 'subtract' => [static fn (TestExampleMoney $money) => $money->subtract(Money::USD('1'))];
        yield 'multiply' => [static fn (TestExampleMoney $money) => $money->multiply(2)];
        yield 'divide' => [static fn (TestExampleMoney $money) => $money->divide(2)];
        yield 'mod' => [static fn (TestExampleMoney $money) => $money->mod(Money::USD('3'))];
        yield 'absolute' => [static fn (TestExampleMoney $money) => $money->absolute()];
        yield 'negative' => [static fn (TestExampleMoney $money) => $money->negative()];
        yield 'round' => [static fn (TestExampleMoney $money) => $money->round()];
        yield 'allocate' => [static fn (TestExampleMoney $money) => $money->allocate(1, 2)];
        yield 'allocateTo' => [static fn (TestExampleMoney $money) => $money->allocateTo(3)];
    }

    /**
     * @param \Closure(TestExampleMoney): mixed $operation
     */
    #[DataProvider('dataReturnsMoneyOfTheSameClassAsTheOriginalProvider')]
    public function testReturnsMoneyOfTheSameClassAsTheOriginal(\Closure $operation): void
    {
        $result = $operation(TestExampleMoney::USD('10'));

        $parts = is_array($result) ? $result : [$result];
        $this->assertNotEmpty($parts);
        $this->assertContainsOnlyInstancesOf(TestExampleMoney::class, $parts);
    }
}
