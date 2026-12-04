<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroDivisorException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Percent;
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
     * @param int|float|numeric-string $divisor
     */
    #[TestWith([0])]
    #[TestWith(['0'])]
    #[TestWith(['0.00'])]
    #[TestWith(['-0'])]
    #[TestWith(['0.000000000000001'])]
    #[TestWith(['-0.000000000000009'])]
    #[TestWith([0.0])]
    #[TestWith([-0.0])]
    #[TestWith([1e-15])]
    public function testThrowsExceptionWhenDividingByZero(int|float|string $divisor): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot divide money by zero.');

        $_ = Money::USD(6)->divide($divisor);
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

        $_ = Money::USD(10)->multiply($multiplier);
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

        $_ = Money::USD(10)->divide($divisor);
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $expected
     */
    #[TestWith(['10.00', 1.5, '15.00'], 'decimal')]
    #[TestWith(['10.00', 2.0, '20.00'], 'integral')]
    #[TestWith(['10.00', -2.5, '-25.00'], 'negative')]
    #[TestWith(['10.00', -0.0, '0.00'], 'negative zero')]
    #[TestWith(['1.00', 1.005, '1.01'], 'half with 15 significant digits, not as its binary value 1.00499…')]
    #[TestWith(['10000000.00', 1e-7, '1.00'], 'small float written with an exponent')]
    #[TestWith(['0.01', 1.2345678901234567e14, '1234567890123.46'], 'large float written with an exponent')]
    public function testMultipliesByAFloat(string $amount, float $multiplier, string $expected): void
    {
        $this->assertSame($expected, Money::EUR($amount)->multiply($multiplier)->getDecimal());
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $expected
     */
    #[TestWith(['10.00', 2.5, '4.00'], 'decimal')]
    #[TestWith(['10.00', -2.5, '-4.00'], 'negative')]
    #[TestWith(['0.01', 1e-7, '100000.00'], 'small float written with an exponent')]
    #[TestWith(['123456789012345.67', 1.2345678901234567e14, '1.00'], 'large float written with an exponent')]
    #[TestWith(['0.01', 1e-14, '1000000000000.00'], 'smallest non-zero divisor')]
    public function testDividesByAFloat(string $amount, float $divisor, string $expected): void
    {
        $this->assertSame($expected, Money::EUR($amount)->divide($divisor)->getDecimal());
    }

    public function testMultipliesAndDividesByAFloatWithFifteenSignificantDigits(): void
    {
        // the shortest decimal of 0.1 + 0.2 is 0.30000000000000004, its digits beyond 15 significant ones are dropped
        $this->assertSame('3.00', Money::EUR('10.00')->multiply(0.1 + 0.2, RoundMode::Up)->getDecimal());
        $this->assertSame('0.01', Money::EUR('0.05')->multiply(0.1 + 0.2, RoundMode::HalfDown)->getDecimal());
        // the shortest decimal of 1.1 * 3 is 3.3000000000000003
        $this->assertSame('33.00', Money::EUR('10.00')->multiply(1.1 * 3, RoundMode::Up)->getDecimal());
        $this->assertSame('3.00', Money::EUR('9.90')->divide(1.1 * 3, RoundMode::Down)->getDecimal());
        $this->assertSame('0.01', Money::EUR('10.00')->multiply(1e-7, RoundMode::Up)->getDecimal());
        // the float 1.1 is 1.100000000000000088… in binary, which would give a quotient just below 3
        $this->assertSame('3.00', Money::EUR('3.30')->divide(1.1, RoundMode::Down)->getDecimal());
        // a float with more significant digits is rounded to 15 of them
        $this->assertSame('12345678901234.60', Money::EUR('1.00')->multiply(12345678901234.56)->getDecimal());
    }

    /**
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function dataThrowsExceptionForAFloatThatIsNotFiniteProvider(): iterable
    {
        yield 'multiply by NAN' => [static fn () => Money::USD('10')->multiply(NAN)];
        yield 'multiply by INF' => [static fn () => Money::USD('10')->multiply(INF)];
        yield 'divide by NAN' => [static fn () => Money::USD('10')->divide(NAN)];
        yield 'divide by -INF' => [static fn () => Money::USD('10')->divide(-INF)];
        yield 'isRatioOf with a NAN numerator' => [static fn () => Money::USD('10')->isRatioOf(Money::USD('20'), NAN, denominator: 2)];
        yield 'isRatioOf with an INF denominator' => [static fn () => Money::USD('10')->isRatioOf(Money::USD('20'), numerator: 1, denominator: INF)];
        yield 'allocate with an INF ratio' => [static fn () => Money::USD('10')->allocate(1, INF)];
    }

    /**
     * @param \Closure(): mixed $operation
     */
    #[DataProvider('dataThrowsExceptionForAFloatThatIsNotFiniteProvider')]
    public function testThrowsExceptionForAFloatThatIsNotFinite(\Closure $operation): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessageMatches('/^Float must be a finite number, -?(NAN|INF) given\.\z/');

        $operation();
    }

    public function testDividesByTheSmallestNonZeroDivisor(): void
    {
        $this->assertSame('1000000000000.00', Money::USD('0.01')->divide('0.00000000000001')->getDecimal());
    }

    public function testMultipliesAndDividesWithRoundingHalfUpByDefault(): void
    {
        $this->assertSame('0.03', Money::USD('0.05')->multiply('0.5')->getDecimal());
        $this->assertSame('-0.03', Money::USD('-0.05')->multiply('0.5')->getDecimal());
        $this->assertSame('0.03', Money::USD('0.05')->divide(2)->getDecimal());
        $this->assertSame('-0.03', Money::USD('-0.05')->divide(2)->getDecimal());
        $this->assertSame('0.02', Money::USD('0.05')->divide('2.01')->getDecimal());
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $multiplier
     * @param numeric-string $expected
     */
    #[TestWith(['0.05', '0.5', RoundMode::Up, '0.03'], 'up, half')]
    #[TestWith(['0.12', '0.2', RoundMode::Up, '0.03'], 'up, below half')]
    #[TestWith(['-0.05', '0.5', RoundMode::Up, '-0.02'], 'up, negative half')]
    #[TestWith(['0.05', '0.5', RoundMode::Down, '0.02'], 'down, half')]
    #[TestWith(['0.13', '0.2', RoundMode::Down, '0.02'], 'down, above half')]
    #[TestWith(['-0.05', '0.5', RoundMode::Down, '-0.03'], 'down, negative half')]
    #[TestWith(['0.05', '0.5', RoundMode::HalfUp, '0.03'], 'half up, half')]
    #[TestWith(['0.12', '0.2', RoundMode::HalfUp, '0.02'], 'half up, below half')]
    #[TestWith(['-0.05', '0.5', RoundMode::HalfUp, '-0.03'], 'half up, negative half')]
    #[TestWith(['0.05', '0.5', RoundMode::HalfDown, '0.02'], 'half down, half')]
    #[TestWith(['0.13', '0.2', RoundMode::HalfDown, '0.03'], 'half down, above half')]
    #[TestWith(['0.01', '2.50000000000001', RoundMode::HalfDown, '0.03'], 'half down, just above half')]
    #[TestWith(['-0.05', '0.5', RoundMode::HalfDown, '-0.02'], 'half down, negative half')]
    #[TestWith(['0.05', '0.5', RoundMode::HalfEven, '0.02'], 'half even, half to even below')]
    #[TestWith(['0.07', '0.5', RoundMode::HalfEven, '0.04'], 'half even, half to even above')]
    #[TestWith(['0.13', '0.2', RoundMode::HalfEven, '0.03'], 'half even, above half')]
    #[TestWith(['-0.05', '0.5', RoundMode::HalfEven, '-0.02'], 'half even, negative half to even below')]
    #[TestWith(['-0.07', '0.5', RoundMode::HalfEven, '-0.04'], 'half even, negative half to even above')]
    #[TestWith(['0.05', '0.5', RoundMode::TowardsZero, '0.02'], 'towards zero, half')]
    #[TestWith(['0.19', '0.1', RoundMode::TowardsZero, '0.01'], 'towards zero, above half')]
    #[TestWith(['-0.19', '0.1', RoundMode::TowardsZero, '-0.01'], 'towards zero, negative above half')]
    #[TestWith(['0.05', '0.5', RoundMode::AwayFromZero, '0.03'], 'away from zero, half')]
    #[TestWith(['0.11', '0.1', RoundMode::AwayFromZero, '0.02'], 'away from zero, below half')]
    #[TestWith(['-0.11', '0.1', RoundMode::AwayFromZero, '-0.02'], 'away from zero, negative below half')]
    #[TestWith(['0.05', '0.5', RoundMode::HalfOdd, '0.03'], 'half odd, half to odd above')]
    #[TestWith(['0.07', '0.5', RoundMode::HalfOdd, '0.03'], 'half odd, half to odd below')]
    #[TestWith(['0.12', '0.2', RoundMode::HalfOdd, '0.02'], 'half odd, below half')]
    #[TestWith(['0.13', '0.2', RoundMode::HalfOdd, '0.03'], 'half odd, above half')]
    #[TestWith(['-0.05', '0.5', RoundMode::HalfOdd, '-0.03'], 'half odd, negative half to odd above')]
    #[TestWith(['-0.07', '0.5', RoundMode::HalfOdd, '-0.03'], 'half odd, negative half to odd below')]
    #[TestWith(['0.05', '2', RoundMode::Up, '0.10'], 'exact product')]
    #[TestWith(['0.01', '2.000000000000001', RoundMode::Up, '0.03'], 'digits beyond the scale are rounded too')]
    public function testMultipliesWithTheGivenRoundMode(string $amount, string $multiplier, RoundMode $mode, string $expected): void
    {
        $this->assertSame($expected, Money::USD($amount)->multiply($multiplier, $mode)->getDecimal());
    }

    /**
     * @param numeric-string $amount
     * @param int|numeric-string $divisor
     * @param numeric-string $expected
     */
    #[TestWith(['0.05', 2, RoundMode::Up, '0.03'], 'up, half')]
    #[TestWith(['0.01', 3, RoundMode::Up, '0.01'], 'up, below half')]
    #[TestWith(['-0.05', 2, RoundMode::Up, '-0.02'], 'up, negative half')]
    #[TestWith(['-0.01', 3, RoundMode::Up, '0.00'], 'up, negative to zero')]
    #[TestWith(['0.05', 2, RoundMode::Down, '0.02'], 'down, half')]
    #[TestWith(['0.02', 3, RoundMode::Down, '0.00'], 'down, above half to zero')]
    #[TestWith(['-0.05', 2, RoundMode::Down, '-0.03'], 'down, negative half')]
    #[TestWith(['-0.01', 3, RoundMode::Down, '-0.01'], 'down, negative below half')]
    #[TestWith(['0.05', 2, RoundMode::HalfUp, '0.03'], 'half up, half')]
    #[TestWith(['0.01', 3, RoundMode::HalfUp, '0.00'], 'half up, below half')]
    #[TestWith(['-0.05', 2, RoundMode::HalfUp, '-0.03'], 'half up, negative half')]
    #[TestWith(['0.05', 2, RoundMode::HalfDown, '0.02'], 'half down, half')]
    #[TestWith(['0.02', 3, RoundMode::HalfDown, '0.01'], 'half down, above half')]
    #[TestWith(['-0.05', 2, RoundMode::HalfDown, '-0.02'], 'half down, negative half')]
    #[TestWith(['0.05', 2, RoundMode::HalfEven, '0.02'], 'half even, half to even below')]
    #[TestWith(['0.07', 2, RoundMode::HalfEven, '0.04'], 'half even, half to even above')]
    #[TestWith(['0.02', 3, RoundMode::HalfEven, '0.01'], 'half even, above half')]
    #[TestWith(['-0.05', 2, RoundMode::HalfEven, '-0.02'], 'half even, negative half to even below')]
    #[TestWith(['-0.07', 2, RoundMode::HalfEven, '-0.04'], 'half even, negative half to even above')]
    #[TestWith(['0.05', 2, RoundMode::TowardsZero, '0.02'], 'towards zero, half')]
    #[TestWith(['0.02', 3, RoundMode::TowardsZero, '0.00'], 'towards zero, above half')]
    #[TestWith(['-0.05', 2, RoundMode::TowardsZero, '-0.02'], 'towards zero, negative half')]
    #[TestWith(['-0.02', 3, RoundMode::TowardsZero, '0.00'], 'towards zero, negative above half')]
    #[TestWith(['0.05', 2, RoundMode::AwayFromZero, '0.03'], 'away from zero, half')]
    #[TestWith(['0.01', 3, RoundMode::AwayFromZero, '0.01'], 'away from zero, below half')]
    #[TestWith(['-0.05', 2, RoundMode::AwayFromZero, '-0.03'], 'away from zero, negative half')]
    #[TestWith(['-0.01', 3, RoundMode::AwayFromZero, '-0.01'], 'away from zero, negative below half')]
    #[TestWith(['0.05', 2, RoundMode::HalfOdd, '0.03'], 'half odd, half to odd above')]
    #[TestWith(['0.07', 2, RoundMode::HalfOdd, '0.03'], 'half odd, half to odd below')]
    #[TestWith(['0.01', 3, RoundMode::HalfOdd, '0.00'], 'half odd, below half')]
    #[TestWith(['0.02', 3, RoundMode::HalfOdd, '0.01'], 'half odd, above half')]
    #[TestWith(['-0.05', 2, RoundMode::HalfOdd, '-0.03'], 'half odd, negative half to odd above')]
    #[TestWith(['-0.07', 2, RoundMode::HalfOdd, '-0.03'], 'half odd, negative half to odd below')]
    #[TestWith(['0.05', '0.4', RoundMode::HalfEven, '0.12'], 'half even, decimal divisor')]
    #[TestWith(['0.06', 2, RoundMode::Down, '0.03'], 'exact quotient')]
    public function testDividesWithTheGivenRoundMode(string $amount, int|string $divisor, RoundMode $mode, string $expected): void
    {
        $this->assertSame($expected, Money::USD($amount)->divide($divisor, $mode)->getDecimal());
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $multiplier
     * @param numeric-string $expected
     */
    #[TestWith(['0.01', '0.000000000000001', RoundMode::Up, '0.01'], 'up, just beyond the scale')]
    #[TestWith(['0.01', '0.00000000000000000000000001', RoundMode::Up, '0.01'], 'up, far beyond the scale')]
    #[TestWith(['0.01', '0.00000000000001', RoundMode::Up, '0.01'], 'up, at the scale')]
    #[TestWith(['-0.01', '0.000000000000001', RoundMode::Up, '0.00'], 'up, negative')]
    #[TestWith(['0.01', '2.000000000000001', RoundMode::Up, '0.03'], 'up, with an integer part')]
    #[TestWith(['0.01', '0.000000000000001', RoundMode::AwayFromZero, '0.01'], 'away from zero')]
    #[TestWith(['-0.01', '0.000000000000001', RoundMode::AwayFromZero, '-0.01'], 'away from zero, negative')]
    #[TestWith(['0.01', '-0.000000000000001', RoundMode::AwayFromZero, '-0.01'], 'away from zero, negative multiplier')]
    #[TestWith(['-0.01', '-2.000000000000001', RoundMode::AwayFromZero, '0.03'], 'away from zero, both negative')]
    #[TestWith(['0.01', '0.000000000000001', RoundMode::Down, '0.00'], 'down')]
    #[TestWith(['-0.01', '0.000000000000001', RoundMode::Down, '-0.01'], 'down, negative')]
    #[TestWith(['0.01', '-0.000000000000001', RoundMode::Down, '-0.01'], 'down, negative multiplier')]
    #[TestWith(['-0.01', '2.000000000000001', RoundMode::Down, '-0.03'], 'down, negative with an integer part')]
    #[TestWith(['0.01', '0.000000000000001', RoundMode::TowardsZero, '0.00'], 'towards zero')]
    #[TestWith(['-0.01', '2.000000000000001', RoundMode::TowardsZero, '-0.02'], 'towards zero, negative')]
    #[TestWith(['0.01', '0.000000000000001', RoundMode::HalfUp, '0.00'], 'half up, below half')]
    #[TestWith(['0.01', '0.500000000000001', RoundMode::HalfDown, '0.01'], 'half down, just above half')]
    #[TestWith(['-0.01', '0.500000000000001', RoundMode::HalfDown, '-0.01'], 'half down, negative just above half')]
    #[TestWith(['0.01', '0.5000000000000000', RoundMode::HalfDown, '0.00'], 'half down, half with zeros beyond the scale')]
    #[TestWith(['0.01', '0.500000000000001', RoundMode::HalfEven, '0.01'], 'half even, just above half')]
    #[TestWith(['0.03', '0.500000000000001', RoundMode::HalfOdd, '0.02'], 'half odd, just above half')]
    public function testMultipliesWithDigitsBeyondTheScale(string $amount, string $multiplier, RoundMode $mode, string $expected): void
    {
        $this->assertSame($expected, Money::USD($amount)->multiply($multiplier, $mode)->getDecimal());
    }

    public function testRoundsAProductBeyondTheRangeOfFloats(): void
    {
        // the product -10^-401 is zero as a float, but it is negative
        $multiplier = '-0.' . str_repeat('0', 400) . '1';

        $this->assertSame('-0.01', Money::USD('0.01')->multiply($multiplier, RoundMode::Down)->getDecimal());
    }

    /**
     * @param numeric-string $amount
     * @param numeric-string $divisor
     * @param numeric-string $expected
     */
    #[TestWith(['0.01', '1000000000000000', RoundMode::Up, '0.01'], 'up, just beyond the scale')]
    #[TestWith(['0.01', '3000000000000000000000000', RoundMode::Up, '0.01'], 'up, far beyond the scale')]
    #[TestWith(['0.01', '100000000000000', RoundMode::Up, '0.01'], 'up, at the scale')]
    #[TestWith(['-0.01', '1000000000000000', RoundMode::Up, '0.00'], 'up, negative')]
    #[TestWith(['0.02', '0.9999999999999999', RoundMode::Up, '0.03'], 'up, with an integer part')]
    #[TestWith(['0.03', '1.5000000000000000', RoundMode::Up, '0.02'], 'up, exact quotient with zeros beyond the scale')]
    #[TestWith(['0.01', '1000000000000000', RoundMode::AwayFromZero, '0.01'], 'away from zero')]
    #[TestWith(['-0.01', '1000000000000000', RoundMode::AwayFromZero, '-0.01'], 'away from zero, negative')]
    #[TestWith(['0.01', '-1000000000000000', RoundMode::AwayFromZero, '-0.01'], 'away from zero, negative divisor')]
    #[TestWith(['-0.02', '-0.9999999999999999', RoundMode::AwayFromZero, '0.03'], 'away from zero, both negative')]
    #[TestWith(['0.01', '1000000000000000', RoundMode::Down, '0.00'], 'down')]
    #[TestWith(['-0.01', '1000000000000000', RoundMode::Down, '-0.01'], 'down, negative')]
    #[TestWith(['0.01', '-1000000000000000', RoundMode::Down, '-0.01'], 'down, negative divisor')]
    #[TestWith(['-0.02', '0.9999999999999999', RoundMode::Down, '-0.03'], 'down, negative with an integer part')]
    #[TestWith(['0.01', '1000000000000000', RoundMode::TowardsZero, '0.00'], 'towards zero')]
    #[TestWith(['-0.02', '0.9999999999999999', RoundMode::TowardsZero, '-0.02'], 'towards zero, negative')]
    #[TestWith(['0.01', '1000000000000000', RoundMode::HalfUp, '0.00'], 'half up, below half')]
    #[TestWith(['0.01', '2.00000000000004', RoundMode::HalfUp, '0.00'], 'half up, just below half')]
    #[TestWith(['0.01', '1.999999999999999', RoundMode::HalfDown, '0.01'], 'half down, just above half')]
    #[TestWith(['-0.01', '1.999999999999999', RoundMode::HalfDown, '-0.01'], 'half down, negative just above half')]
    #[TestWith(['0.01', '1.999999999999999', RoundMode::HalfEven, '0.01'], 'half even, just above half')]
    #[TestWith(['0.03', '1.999999999999999', RoundMode::HalfOdd, '0.02'], 'half odd, just above half')]
    public function testDividesWithDigitsBeyondTheScale(string $amount, string $divisor, RoundMode $mode, string $expected): void
    {
        $this->assertSame($expected, Money::USD($amount)->divide($divisor, $mode)->getDecimal());
    }

    /**
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function dataThrowsDivisionByZeroExceptionsCatchableAsZeroDivisorAndInvalidArgumentProvider(): iterable
    {
        yield 'divide' => [static fn () => Money::USD('10')->divide(0)];
        yield 'mod' => [static fn () => Money::USD('10')->mod(Money::USD('0'))];
        yield 'ratioOf' => [static fn () => Money::USD('10')->ratioOf(Money::USD('0'))];
        yield 'isRatioOf with a zero total' => [static fn () => Money::USD('10')->isRatioOf(Money::USD('0'), numerator: 1, denominator: 2)];
        yield 'isRatioOf with a zero denominator' => [static fn () => Money::USD('10')->isRatioOf(Money::USD('20'), numerator: 1, denominator: 0)];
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
        yield 'compare' => [static fn () => Money::EUR('10')->compare(Money::USD('10'))];
        yield 'lessThan' => [static fn () => Money::EUR('10')->lessThan(Money::USD('10'))];
        yield 'lessThanOrEqual' => [static fn () => Money::EUR('10')->lessThanOrEqual(Money::USD('10'))];
        yield 'greaterThan' => [static fn () => Money::EUR('10')->greaterThan(Money::USD('10'))];
        yield 'greaterThanOrEqual' => [static fn () => Money::EUR('10')->greaterThanOrEqual(Money::USD('10'))];
        yield 'mod' => [static fn () => Money::USD('10')->mod(Money::EUR('3'))];
        yield 'ratioOf' => [static fn () => Money::USD('10')->ratioOf(Money::EUR('10'))];
        yield 'isRatioOf' => [static fn () => Money::USD('10')->isRatioOf(Money::EUR('10'), numerator: 1, denominator: 1)];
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

        $_ = Money::USD('10')->mod(Money::USD('0'));
    }

    #[TestWith(['25', '100', '0.25'], 'exact ratio without trailing zeros')]
    #[TestWith(['5.50', '10', '0.55'], 'exact ratio of decimal amounts')]
    #[TestWith(['100', '25', '4'], 'integer without the decimal point')]
    #[TestWith(['100', '10', '10'], 'integer with trailing zeros')]
    #[TestWith(['-1000', '10', '-100'], 'negative integer with trailing zeros')]
    #[TestWith(['10', '10', '1'], 'one')]
    #[TestWith(['0', '10', '0'], 'zero')]
    #[TestWith(['-5', '10', '-0.5'], 'negative amount')]
    #[TestWith(['10', '-4', '-2.5'], 'negative denominator')]
    #[TestWith(['-1', '-4', '0.25'], 'both negative')]
    #[TestWith(['1', '3', '0.33333333333333'], 'rounded down')]
    #[TestWith(['2', '3', '0.66666666666667'], 'rounded up')]
    #[TestWith(['-1', '3', '-0.33333333333333'], 'negative rounded towards zero')]
    #[TestWith(['-2', '3', '-0.66666666666667'], 'negative rounded away from zero')]
    #[TestWith(['10000000000000149.99', '10000000000000000.00', '1.00000000000001'], '15th digit 4 followed by non-zero digits')]
    #[TestWith(['10000000000000150.00', '10000000000000000.00', '1.00000000000002'], '15th digit 5 rounded half away from zero')]
    #[TestWith(['-10000000000000150.00', '10000000000000000.00', '-1.00000000000002'], 'negative 15th digit 5 rounded half away from zero')]
    #[TestWith(['0.05', '10000000000000.00', '0.00000000000001'], 'smallest ratio rounded up from half')]
    #[TestWith(['-0.05', '10000000000000.00', '-0.00000000000001'], 'smallest negative ratio rounded away from zero from half')]
    #[TestWith(['1234567890129.95', '10000000000000.00', '0.123456789013'], 'trailing zeros from rounding up')]
    #[TestWith(['0.04', '10000000000000.00', '0'], 'positive ratio rounded to zero')]
    #[TestWith(['-0.04', '10000000000000.00', '0'], 'negative ratio rounded to zero without the minus sign')]
    #[TestWith(['-0.01', '100000000000000000.00', '0'], 'negative ratio far below the scale without the minus sign')]
    public function testReturnsTheRatioOfTwoAmounts(string $amount, string $denominator, string $expected): void
    {
        $this->assertSame($expected, Money::USD($amount)->ratioOf(Money::USD($denominator)));
    }

    public function testThrowsExceptionWhenRatioOfZero(): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot calculate the ratio of money to a zero amount.');

        Money::USD('10')->ratioOf(Money::USD('0'));
    }

    #[TestWith(['2.00', '3.00', 2, 3], 'repeating ratio')]
    #[TestWith(['2.00', '3.00', 4, 6], 'unreduced ratio')]
    #[TestWith(['2.00', '3.00', 1, '1.5'], 'decimal denominator')]
    #[TestWith(['5.50', '10.00', '0.55', 1], 'decimal numerator')]
    #[TestWith(['5.50', '10.00', '1.1', '2'], 'decimal numerator and string denominator')]
    #[TestWith(['5.50', '10.00', '.55', '1.'], 'decimal notation without digits on one side')]
    #[TestWith(['10.00', '10.00', 1, 1], 'whole')]
    #[TestWith(['20.00', '10.00', '2', '1.000'], 'more than the whole with trailing zeros')]
    #[TestWith(['0.00', '10.00', 0, 7], 'zero part and zero numerator')]
    #[TestWith(['0.00', '10.00', '-0.00', '3'], 'zero part and negative zero numerator')]
    #[TestWith(['-2.00', '3.00', -2, 3], 'negative amount and numerator')]
    #[TestWith(['-2.00', '3.00', 2, -3], 'negative amount and denominator')]
    #[TestWith(['2.00', '-3.00', -2, 3], 'negative total')]
    #[TestWith(['-2.00', '-3.00', 2, 3], 'both amounts negative')]
    #[TestWith(['2.00', '3.00', -2, -3], 'both numbers negative')]
    #[TestWith(['0.01', '10000000000000000.00', 1, '1000000000000000000'], 'ratio far below the scale of ratioOf()')]
    #[TestWith(['0.01', '0.03', '0.000000000000001', '0.000000000000003'], 'numbers far below the scale of divide()')]
    #[TestWith(['100', '300', 1, 3], 'currency without minor units')]
    #[TestWith(['2.00', '3.00', 2.0, 3.0], 'float numerator and denominator')]
    #[TestWith(['5.50', '10.00', 0.55, 1], 'float numerator with 15 significant digits, not as its binary value 0.55000000000000004…')]
    #[TestWith(['2.00', '3.00', 1, 1.5], 'float denominator')]
    #[TestWith(['0.01', '100000.00', 1e-7, 1], 'float numerator written with an exponent')]
    #[TestWith(['0.00', '10.00', -0.0, 3], 'float negative zero numerator')]
    #[TestWith(['0.03', '0.10', 0.1 + 0.2, 1], 'float numerator with a binary error beyond 15 significant digits')]
    public function testTellsTheAmountIsTheRatioOfAnotherAmount(string $amount, string $total, int|float|string $numerator, int|float|string $denominator): void
    {
        $this->assertTrue(Money::USD($amount)->isRatioOf(Money::USD($total), $numerator, $denominator));
    }

    #[TestWith(['0.67', '1.00', 2, 3], 'ratio rounded to minor units')]
    #[TestWith(['2.00', '3.00', '0.66666666666667', 1], 'ratio rounded by ratioOf()')]
    #[TestWith(['2.00', '3.00', 3, 2], 'inverse ratio')]
    #[TestWith(['2.00', '3.00', -2, 3], 'opposite sign')]
    #[TestWith(['-2.00', '3.00', 2, 3], 'negative amount')]
    #[TestWith(['5.50', '10.00', '0.5500000000000000001', 1], 'non-zero digit beyond the scale of ratioOf()')]
    #[TestWith(['0.01', '10000000000000000.00', 1, '999999999999999999'], 'ratio far below the scale of ratioOf()')]
    #[TestWith(['0.00', '10.00', 1, 3], 'zero part')]
    #[TestWith(['1.00', '10.00', 0, 3], 'zero numerator')]
    #[TestWith(['0.03', '0.10', 0.30000000000001, 1], 'float numerator differing in the 14th significant digit')]
    public function testTellsTheAmountIsNotTheRatioOfAnotherAmount(string $amount, string $total, int|float|string $numerator, int|float|string $denominator): void
    {
        $this->assertFalse(Money::USD($amount)->isRatioOf(Money::USD($total), $numerator, $denominator));
    }

    #[TestWith(['25', '100'])]
    #[TestWith(['5.50', '10'])]
    #[TestWith(['-1000', '10'])]
    #[TestWith(['0', '10'])]
    #[TestWith(['10', '-4'])]
    #[TestWith(['-1', '-4'])]
    public function testTellsTheAmountIsTheExactRatioReturnedByRatioOf(string $amount, string $total): void
    {
        $money = Money::USD($amount);

        $this->assertTrue($money->isRatioOf(Money::USD($total), $money->ratioOf(Money::USD($total)), denominator: 1));
    }

    #[TestWith(['1', '3'])]
    #[TestWith(['-2', '3'])]
    #[TestWith(['10000000000000149.99', '10000000000000000.00'])]
    #[TestWith(['0.05', '10000000000000.00'])]
    #[TestWith(['0.04', '10000000000000.00'])]
    public function testTellsTheAmountIsNotTheRoundedRatioReturnedByRatioOf(string $amount, string $total): void
    {
        $money = Money::USD($amount);

        $this->assertFalse($money->isRatioOf(Money::USD($total), $money->ratioOf(Money::USD($total)), denominator: 1));
        $this->assertTrue($money->isRatioOf(Money::USD($total), $money->getCents(), Money::USD($total)->getCents()));
    }

    public function testThrowsExceptionWhenIsRatioOfZero(): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot calculate the ratio of money to a zero amount.');

        // without the check any ratio would be true, as 0 × denominator = 0 × numerator
        Money::USD('0')->isRatioOf(Money::USD('0'), numerator: 1, denominator: 3);
    }

    #[TestWith([0])]
    #[TestWith(['-0.00'])]
    #[TestWith(['.0'])]
    #[TestWith([0.0])]
    #[TestWith([-0.0])]
    public function testThrowsExceptionWhenIsRatioOfWithZeroDenominator(int|float|string $denominator): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot compare the ratio of money with a ratio whose denominator is zero.');

        Money::USD('0')->isRatioOf(Money::USD('10'), numerator: 0, denominator: $denominator);
    }

    public function testThrowsExceptionWhenIsRatioOfWithNumeratorNotInDecimalNotation(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Numerator must be an integer or a number in decimal notation, "1e2" given.');

        // the notation is checked before the currency and the zero total
        Money::USD('10')->isRatioOf(Money::EUR('0'), '1e2', denominator: 1);
    }

    public function testThrowsExceptionWhenIsRatioOfWithDenominatorNotInDecimalNotation(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Denominator must be an integer or a number in decimal notation, "0e0" given.');

        Money::USD('10')->isRatioOf(Money::EUR('0'), numerator: 1, denominator: '0e0');
    }

    /**
     * @return iterable<string, array{\Closure(TestExampleMoney): mixed}>
     */
    public static function dataReturnsMoneyOfTheSameClassAsTheOriginalProvider(): iterable
    {
        yield 'add' => [static fn (TestExampleMoney $money) => $money->add(Money::USD('1'))];
        yield 'subtract' => [static fn (TestExampleMoney $money) => $money->subtract(Money::USD('1'))];
        yield 'multiply' => [static fn (TestExampleMoney $money) => $money->multiply(2)];
        yield 'multiply by a float' => [static fn (TestExampleMoney $money) => $money->multiply(1.5)];
        yield 'divide' => [static fn (TestExampleMoney $money) => $money->divide(2)];
        yield 'divide by a float' => [static fn (TestExampleMoney $money) => $money->divide(2.5)];
        yield 'multiply by a percentage' => [
            static fn (TestExampleMoney $money) => $money->multiply(new Percent('21')),
        ];
        yield 'divide by a percentage' => [static fn (TestExampleMoney $money) => $money->divide(new Percent('121'))];
        yield 'mod' => [static fn (TestExampleMoney $money) => $money->mod(Money::USD('3'))];
        yield 'absolute' => [static fn (TestExampleMoney $money) => $money->absolute()];
        yield 'negative' => [static fn (TestExampleMoney $money) => $money->negative()];
        yield 'round' => [static fn (TestExampleMoney $money) => $money->round()];
        yield 'allocate' => [static fn (TestExampleMoney $money) => $money->allocate(1, 2)];
        yield 'allocate by floats' => [static fn (TestExampleMoney $money) => $money->allocate(0.5, 1.5)];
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
