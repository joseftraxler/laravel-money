<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\MoneyAssertion;
use JosefTraxler\LaravelMoney\Support\NumberAssertion;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class AssertTest extends TestCase
{
    public function testReturnsAssertionsByTheTypeOfTheValue(): void
    {
        $this->assertInstanceOf(MoneyAssertion::class, Assert::that(Money::EUR('1.00')));
        $this->assertInstanceOf(NumberAssertion::class, Assert::that(1));
        $this->assertInstanceOf(NumberAssertion::class, Assert::that('1.00'));
    }

    public function testPassesForMoneyInTheSameCurrency(): void
    {
        Assert::that(Money::EUR('1.00'))->hasSameCurrencyAs(Money::EUR('2.00'), Money::EUR('3.00'));
        Assert::that(Money::EUR('1.00'))->hasSameCurrencyAs();

        $this->addToAssertionCount(1);
    }

    public function testThrowsExceptionForMoneyInAnotherCurrencyExpectingTheCurrencyOfTheAssertedMoney(): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "EUR", "USD" given.');

        Assert::that(Money::EUR('1.00'))->hasSameCurrencyAs(Money::EUR('2.00'), Money::USD('3.00'));
    }

    #[TestWith(['EUR'])]
    #[TestWith(['eur'])]
    public function testPassesForMoneyInTheCurrency(string $currency): void
    {
        Assert::that(Money::EUR('1.00'))->hasCurrency($currency);
        Assert::that(Money::EUR('1.00'))->hasCurrency(Currency::of($currency));

        $this->addToAssertionCount(1);
    }

    public function testThrowsExceptionForMoneyInAnotherCurrencyExpectingTheGivenCurrency(): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "USD", "EUR" given.');

        Assert::that(Money::EUR('1.00'))->hasCurrency(Currency::of('USD'));
    }

    public function testPassesForNonZeroRemainderDivisor(): void
    {
        Assert::that(Money::EUR('0.01'))->isNonZeroRemainderDivisor();
        Assert::that(Money::EUR('-0.01'))->isNonZeroRemainderDivisor();

        $this->addToAssertionCount(1);
    }

    public function testThrowsExceptionForZeroRemainderDivisor(): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot calculate the remainder of money divided by a zero amount.');

        Assert::that(Money::EUR('0.00'))->isNonZeroRemainderDivisor();
    }

    public function testPassesForNonZeroRatioDenominator(): void
    {
        Assert::that(Money::EUR('0.01'))->isNonZeroRatioDenominator();
        Assert::that(Money::EUR('-0.01'))->isNonZeroRatioDenominator();

        $this->addToAssertionCount(1);
    }

    public function testThrowsExceptionForZeroRatioDenominator(): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot calculate the ratio of money to a zero amount.');

        Assert::that(Money::EUR('0.00'))->isNonZeroRatioDenominator();
    }

    #[TestWith([12, '12'])]
    #[TestWith([-12, '-12'])]
    #[TestWith(['12', '12'])]
    #[TestWith(['+12.50', '+12.50'])]
    #[TestWith(['-0.001', '-0.001'])]
    #[TestWith(['00012.50', '00012.50'])]
    public function testReturnsAmountInDecimalNotationAsString(int|string $amount, string $expected): void
    {
        $this->assertSame($expected, Assert::that($amount)->asAmountInDecimalNotation());
    }

    #[TestWith(['.5'])]
    #[TestWith(['5.'])]
    #[TestWith(['1e2'])]
    #[TestWith([' 2'])]
    #[TestWith(["2\n"])]
    #[TestWith(['abc'])]
    #[TestWith([''])]
    public function testThrowsExceptionForAmountNotInDecimalNotation(string $amount): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Amount must be an integer or a number in decimal notation, "%s" given.', $amount));

        Assert::that($amount)->asAmountInDecimalNotation();
    }

    #[TestWith([12])]
    #[TestWith(['-12.50'])]
    public function testPassesForAmountInDecimalNotation(int|string $amount): void
    {
        Assert::that($amount)->isAmountInDecimalNotation();

        $this->addToAssertionCount(1);
    }

    #[TestWith(['.5'])]
    #[TestWith(['1e2'])]
    public function testThrowsExceptionForAmountNotInDecimalNotationOnCheck(string $amount): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Amount must be an integer or a number in decimal notation, "%s" given.', $amount));

        Assert::that($amount)->isAmountInDecimalNotation();
    }

    #[TestWith([3, '3'])]
    #[TestWith(['-2.5', '-2.5'])]
    #[TestWith(['.5', '.5'])]
    #[TestWith(['5.', '5.'])]
    public function testReturnsMultiplierInDecimalNotationAsString(int|string $multiplier, string $expected): void
    {
        $this->assertSame($expected, Assert::that($multiplier)->asMultiplierInDecimalNotation());
    }

    #[TestWith(['1e2'])]
    #[TestWith([' 2'])]
    #[TestWith(['.'])]
    public function testThrowsExceptionForMultiplierNotInDecimalNotation(string $multiplier): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Multiplier must be an integer or a number in decimal notation, "%s" given.', $multiplier));

        Assert::that($multiplier)->asMultiplierInDecimalNotation();
    }

    #[TestWith([3, '3'])]
    #[TestWith(['-2.5', '-2.5'])]
    #[TestWith(['.5', '.5'])]
    #[TestWith(['0', '0'])]
    public function testReturnsDivisorInDecimalNotationAsString(int|string $divisor, string $expected): void
    {
        $this->assertSame($expected, Assert::that($divisor)->asDivisorInDecimalNotation());
    }

    #[TestWith(['1e2'])]
    #[TestWith([' 2'])]
    #[TestWith(['.'])]
    public function testThrowsExceptionForDivisorNotInDecimalNotation(string $divisor): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Divisor must be an integer or a number in decimal notation, "%s" given.', $divisor));

        Assert::that($divisor)->asDivisorInDecimalNotation();
    }

    #[TestWith([3, '3'])]
    #[TestWith(['1.5', '1.5'])]
    #[TestWith(['.5', '.5'])]
    #[TestWith(['-1', '-1'])]
    public function testReturnsRatioInDecimalNotationAsString(int|string $ratio, string $expected): void
    {
        $this->assertSame($expected, Assert::that($ratio)->asRatioInDecimalNotation());
    }

    #[TestWith(['1e2'])]
    #[TestWith([' 2'])]
    #[TestWith(['.'])]
    public function testThrowsExceptionForRatioNotInDecimalNotation(string $ratio): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Ratio must be an integer or a number in decimal notation, "%s" given.', $ratio));

        Assert::that($ratio)->asRatioInDecimalNotation();
    }

    #[TestWith([1])]
    #[TestWith([-1])]
    #[TestWith(['0.5'])]
    #[TestWith(['-.5'])]
    #[TestWith(['0.00000000000001'])]
    public function testPassesForNonZeroDivisor(int|string $divisor): void
    {
        Assert::that($divisor)->isNonZeroDivisor();

        $this->addToAssertionCount(1);
    }

    #[TestWith([0])]
    #[TestWith(['-0.00'])]
    #[TestWith(['.0'])]
    #[TestWith(['0.000000000000009'])]
    public function testThrowsExceptionForZeroDivisorIgnoringDigitsBeyondTheScale(int|string $divisor): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot divide money by zero.');

        Assert::that($divisor)->isNonZeroDivisor();
    }

    public function testThrowsExceptionForDivisorNotInDecimalNotationBeforeCheckingZero(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Divisor must be an integer or a number in decimal notation, "0e1" given.');

        Assert::that('0e1')->isNonZeroDivisor();
    }

    #[TestWith([12, 2])]
    #[TestWith(['12', 0])]
    #[TestWith(['12.34', 2])]
    #[TestWith(['12.3400', 2])]
    #[TestWith(['12.000', 0])]
    public function testPassesForAmountWithoutNonZeroDigitsBeyondThePrecision(int|string $amount, int $precision): void
    {
        Assert::that($amount)->hasNoNonZeroDigitsBeyond($precision);

        $this->addToAssertionCount(1);
    }

    #[TestWith(['12.345', 2])]
    #[TestWith(['12.3401', 2])]
    #[TestWith(['12.5', 0])]
    public function testThrowsExceptionForAmountWithNonZeroDigitsBeyondThePrecision(string $amount, int $precision): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Amount must not have non-zero digits beyond the currency precision of %d decimal places, "%s" given.', $precision, $amount));

        Assert::that($amount)->hasNoNonZeroDigitsBeyond($precision);
    }

    public function testReportsTheAmountAsGivenForNonZeroDigitsBeyondThePrecision(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Amount must not have non-zero digits beyond the currency precision of 2 decimal places, "1 234,567 Kč" given.');

        Assert::that('1234.567')->hasNoNonZeroDigitsBeyond(precision: 2, givenAs: '1 234,567 Kč');
    }

    #[TestWith([150, '150'])]
    #[TestWith([-150, '-150'])]
    #[TestWith(['+150', '+150'])]
    #[TestWith(['00150', '00150'])]
    public function testReturnsCentsInIntegerNotationAsString(int|string $cents, string $expected): void
    {
        $this->assertSame($expected, Assert::that($cents)->asCentsInIntegerNotation());
    }

    #[TestWith(['150.00'])]
    #[TestWith(['1.5'])]
    #[TestWith(['1e2'])]
    #[TestWith([' 2'])]
    #[TestWith(["2\n"])]
    #[TestWith([''])]
    public function testThrowsExceptionForCentsNotInIntegerNotation(string $cents): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Cents must be an integer or a numeric-string without a decimal point, "%s" given.', $cents));

        Assert::that($cents)->asCentsInIntegerNotation();
    }

    #[TestWith([150])]
    #[TestWith(['150'])]
    #[TestWith(['150.00'])]
    #[TestWith(['-150.0'])]
    public function testPassesForWholeNumberOfCents(int|string $cents): void
    {
        Assert::that($cents)->isWholeNumberOfCents();

        $this->addToAssertionCount(1);
    }

    #[TestWith(['1.5'])]
    #[TestWith(['-150.01'])]
    public function testThrowsExceptionForCentsWithNonZeroFraction(string $cents): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Cents must not have a non-zero fractional part, "%s" given.', $cents));

        Assert::that($cents)->isWholeNumberOfCents();
    }
}
