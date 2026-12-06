<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\ExchangeRateException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidJsonException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\NoRatiosException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroPartsException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroRatiosSumException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Assertions;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class AssertTest extends TestCase
{
    public function testReturnsTheAssertionsOfMoneyAndOfAnAmount(): void
    {
        $this->assertInstanceOf(Assertions\Money::class, Assert::that(Money::EUR('1.00')));
        $this->assertInstanceOf(Assertions\Amount::class, Assert::thatAmount(1));
        $this->assertInstanceOf(Assertions\Amount::class, Assert::thatAmount('1.00'));
    }

    public function testChecksReturnTheAssertionSoTheyCanBeChained(): void
    {
        $money = Money::EUR('1.00');
        $assertion = Assert::that($money);

        $this->assertSame($assertion, $assertion->hasSameCurrencyAs(Money::EUR('2.00'))->hasCurrency('EUR'));
        $this->assertSame($money, $assertion->isNonZeroRemainderDivisor()->isNonZeroRatioDenominator()->value());
    }

    #[TestWith([12])]
    #[TestWith(['12.50'])]
    #[TestWith(['-0.10'])]
    public function testValueReturnsTheValueAsGiven(int|string $number): void
    {
        $this->assertSame($number, Assert::thatAmount($number)->isInDecimalNotation()->hasNoNonZeroDigitsBeyond(2)->value());
        $this->assertSame($number, Assert::thatMultiplier($number)->isInDecimalNotation()->value());
        $this->assertSame($number, Assert::thatDivisor($number)->isInDecimalNotation()->isNonZero()->value());
        $this->assertSame($number, Assert::thatPercent($number)->isInDecimalNotation()->value());
        $this->assertSame($number, Assert::thatNumerator($number)->isInDecimalNotation()->value());
        $this->assertSame($number, Assert::thatDenominator($number)->isInDecimalNotation()->isNonZero()->value());
        $this->assertSame($number, Assert::thatCents($number)->value());
    }

    public function testPassesForMoneyInTheSameCurrency(): void
    {
        $money = Money::EUR('1.00');

        $this->assertSame($money, Assert::that($money)->hasSameCurrencyAs(Money::EUR('2.00'), Money::EUR('3.00'))->value());
        $this->assertSame($money, Assert::that($money)->hasSameCurrencyAs()->value());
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
        $money = Money::EUR('1.00');

        $this->assertSame($money, Assert::that($money)->hasCurrency($currency)->hasCurrency(Currency::of($currency))->value());
    }

    public function testThrowsExceptionForMoneyInAnotherCurrencyExpectingTheGivenCurrency(): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "USD", "EUR" given.');

        Assert::that(Money::EUR('1.00'))->hasCurrency(Currency::of('USD'));
    }

    #[TestWith(['0.01'])]
    #[TestWith(['-0.01'])]
    public function testPassesForNonZeroRemainderDivisor(string $amount): void
    {
        $money = Money::EUR($amount);

        $this->assertSame($money, Assert::that($money)->isNonZeroRemainderDivisor()->value());
    }

    public function testThrowsExceptionForZeroRemainderDivisor(): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot calculate the remainder of money divided by a zero amount.');

        Assert::that(Money::EUR('0.00'))->isNonZeroRemainderDivisor();
    }

    #[TestWith(['0.01'])]
    #[TestWith(['-0.01'])]
    public function testPassesForNonZeroRatioDenominator(string $amount): void
    {
        $money = Money::EUR($amount);

        $this->assertSame($money, Assert::that($money)->isNonZeroRatioDenominator()->value());
    }

    public function testThrowsExceptionForZeroRatioDenominator(): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot calculate the ratio of money to a zero amount.');

        Assert::that(Money::EUR('0.00'))->isNonZeroRatioDenominator();
    }

    #[TestWith([12])]
    #[TestWith([-12])]
    #[TestWith(['12'])]
    #[TestWith(['+12.50'])]
    #[TestWith(['-0.001'])]
    #[TestWith(['00012.50'])]
    public function testPassesForAmountInDecimalNotation(int|string $amount): void
    {
        $this->assertSame($amount, Assert::thatAmount($amount)->isInDecimalNotation()->value());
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

        Assert::thatAmount($amount)->isInDecimalNotation();
    }

    #[TestWith([12, 2])]
    #[TestWith(['12', 0])]
    #[TestWith(['12.34', 2])]
    #[TestWith(['12.3400', 2])]
    #[TestWith(['12.000', 0])]
    public function testPassesForAmountWithoutNonZeroDigitsBeyondThePrecision(int|string $amount, int $precision): void
    {
        $this->assertSame($amount, Assert::thatAmount($amount)->hasNoNonZeroDigitsBeyond($precision)->value());
    }

    #[TestWith(['12.345', 2])]
    #[TestWith(['12.3401', 2])]
    #[TestWith(['12.5', 0])]
    public function testThrowsExceptionForAmountWithNonZeroDigitsBeyondThePrecision(string $amount, int $precision): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Amount must not have non-zero digits beyond the currency precision of %d decimal places, "%s" given.', $precision, $amount));

        Assert::thatAmount($amount)->hasNoNonZeroDigitsBeyond($precision);
    }

    public function testReportsTheAmountAsGivenForNonZeroDigitsBeyondThePrecision(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Amount must not have non-zero digits beyond the currency precision of 2 decimal places, "1 234,567 Kč" given.');

        Assert::thatAmount('1234.567')->hasNoNonZeroDigitsBeyond(precision: 2, givenAs: '1 234,567 Kč');
    }

    #[TestWith(['abc'])]
    #[TestWith(['1.5e3'])]
    #[TestWith(['.555'])]
    public function testThrowsExceptionForAmountNotInDecimalNotationBeforeCheckingDigitsBeyondThePrecision(string $amount): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Amount must be an integer or a number in decimal notation, "%s" given.', $amount));

        Assert::thatAmount($amount)->hasNoNonZeroDigitsBeyond(2);
    }

    #[TestWith([3])]
    #[TestWith(['-2.5'])]
    #[TestWith(['.5'])]
    #[TestWith(['5.'])]
    public function testPassesForMultiplierInDecimalNotation(int|string $multiplier): void
    {
        $this->assertSame($multiplier, Assert::thatMultiplier($multiplier)->isInDecimalNotation()->value());
    }

    #[TestWith(['1e2'])]
    #[TestWith([' 2'])]
    #[TestWith(['.'])]
    public function testThrowsExceptionForMultiplierNotInDecimalNotation(string $multiplier): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Multiplier must be an integer or a number in decimal notation, "%s" given.', $multiplier));

        Assert::thatMultiplier($multiplier)->isInDecimalNotation();
    }

    #[TestWith([21])]
    #[TestWith(['-8.1'])]
    #[TestWith(['.5'])]
    #[TestWith(['5.'])]
    public function testPassesForPercentInDecimalNotation(int|string $percent): void
    {
        $this->assertSame($percent, Assert::thatPercent($percent)->isInDecimalNotation()->value());
    }

    #[TestWith(['1e2'])]
    #[TestWith([' 2'])]
    #[TestWith(['21 %'])]
    public function testThrowsExceptionForPercentNotInDecimalNotation(string $percent): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(
            sprintf('Percentage must be an integer or a number in decimal notation, "%s" given.', $percent),
        );

        Assert::thatPercent($percent)->isInDecimalNotation();
    }

    #[TestWith([3])]
    #[TestWith(['-2.5'])]
    #[TestWith(['.5'])]
    #[TestWith(['0'])]
    public function testPassesForDivisorInDecimalNotation(int|string $divisor): void
    {
        $this->assertSame($divisor, Assert::thatDivisor($divisor)->isInDecimalNotation()->value());
    }

    #[TestWith(['1e2'])]
    #[TestWith([' 2'])]
    #[TestWith(['.'])]
    public function testThrowsExceptionForDivisorNotInDecimalNotation(string $divisor): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Divisor must be an integer or a number in decimal notation, "%s" given.', $divisor));

        Assert::thatDivisor($divisor)->isInDecimalNotation();
    }

    #[TestWith([1])]
    #[TestWith([-1])]
    #[TestWith(['0.5'])]
    #[TestWith(['-.5'])]
    #[TestWith(['0.00000000000001'])]
    public function testPassesForNonZeroDivisor(int|string $divisor): void
    {
        $this->assertSame($divisor, Assert::thatDivisor($divisor)->isNonZero()->value());
    }

    #[TestWith([0])]
    #[TestWith(['-0.00'])]
    #[TestWith(['.0'])]
    #[TestWith(['0.000000000000009'])]
    public function testThrowsExceptionForZeroDivisorIgnoringDigitsBeyondTheScale(int|string $divisor): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot divide money by zero.');

        Assert::thatDivisor($divisor)->isNonZero();
    }

    public function testThrowsExceptionForDivisorNotInDecimalNotationBeforeCheckingZero(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Divisor must be an integer or a number in decimal notation, "0e1" given.');

        Assert::thatDivisor('0e1')->isNonZero();
    }

    #[TestWith([3])]
    #[TestWith(['-2.5'])]
    #[TestWith(['.5'])]
    #[TestWith(['0'])]
    public function testPassesForNumeratorInDecimalNotation(int|string $numerator): void
    {
        $this->assertSame($numerator, Assert::thatNumerator($numerator)->isInDecimalNotation()->value());
    }

    #[TestWith(['1e2'])]
    #[TestWith([' 2'])]
    #[TestWith(['.'])]
    public function testThrowsExceptionForNumeratorNotInDecimalNotation(string $numerator): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Numerator must be an integer or a number in decimal notation, "%s" given.', $numerator));

        Assert::thatNumerator($numerator)->isInDecimalNotation();
    }

    #[TestWith([3])]
    #[TestWith(['-2.5'])]
    #[TestWith(['5.'])]
    #[TestWith(['0'])]
    public function testPassesForDenominatorInDecimalNotation(int|string $denominator): void
    {
        $this->assertSame($denominator, Assert::thatDenominator($denominator)->isInDecimalNotation()->value());
    }

    #[TestWith(['1e2'])]
    #[TestWith([' 2'])]
    #[TestWith(['.'])]
    public function testThrowsExceptionForDenominatorNotInDecimalNotation(string $denominator): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Denominator must be an integer or a number in decimal notation, "%s" given.', $denominator));

        Assert::thatDenominator($denominator)->isInDecimalNotation();
    }

    #[TestWith([1])]
    #[TestWith([-1])]
    #[TestWith(['-.5'])]
    #[TestWith(['0.000000000000009'])]
    #[TestWith(['0.0000000000000000000001'])]
    public function testPassesForNonZeroDenominatorWithAllItsDecimalPlaces(int|string $denominator): void
    {
        $this->assertSame($denominator, Assert::thatDenominator($denominator)->isNonZero()->value());
    }

    #[TestWith([0])]
    #[TestWith(['-0.00'])]
    #[TestWith(['.0'])]
    #[TestWith(['0.0000000000000000000000'])]
    public function testThrowsExceptionForZeroDenominator(int|string $denominator): void
    {
        $this->expectException(DivisionByZeroException::class);
        $this->expectExceptionMessage('Cannot compare the ratio of money with a ratio whose denominator is zero.');

        Assert::thatDenominator($denominator)->isNonZero();
    }

    public function testPassesForNonZeroDenominatorBeyondTheRangeOfFloats(): void
    {
        // smaller than the smallest positive float (about 4.9e-324), so it would be zero as a float
        $denominator = '0.' . str_repeat('0', 400) . '1';

        $this->assertSame($denominator, Assert::thatDenominator($denominator)->isNonZero()->value());
    }

    public function testThrowsExceptionForDenominatorNotInDecimalNotationBeforeCheckingZero(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Denominator must be an integer or a number in decimal notation, "0e1" given.');

        Assert::thatDenominator('0e1')->isNonZero();
    }

    #[TestWith([3])]
    #[TestWith(['1.5'])]
    #[TestWith(['.5'])]
    #[TestWith(['-1'])]
    public function testPassesForRatioInDecimalNotation(int|string $ratio): void
    {
        $this->assertSame($ratio, Assert::thatRatio($ratio)->isInDecimalNotation()->value());
    }

    #[TestWith(['1e2'])]
    #[TestWith([' 2'])]
    #[TestWith(['.'])]
    public function testThrowsExceptionForRatioNotInDecimalNotation(string $ratio): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Ratio must be an integer or a number in decimal notation, "%s" given.', $ratio));

        Assert::thatRatio($ratio)->isInDecimalNotation();
    }

    #[TestWith([0])]
    #[TestWith([2])]
    #[TestWith(['0.5'])]
    #[TestWith(['-0.00'])]
    public function testPassesForNonNegativeRatio(int|string $ratio): void
    {
        $this->assertSame($ratio, Assert::thatRatio($ratio)->isNonNegative()->value());
    }

    #[TestWith([-1, '-1'])]
    #[TestWith(['-0.01', '-0.01'])]
    public function testThrowsExceptionForNegativeRatio(int|string $ratio, string $given): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage(sprintf('Ratios must be zero or positive, %s given.', $given));

        Assert::thatRatio($ratio)->isNonNegative();
    }

    public function testThrowsExceptionForNegativeRatioBeyondTheRangeOfFloats(): void
    {
        // greater than the largest negative float (about -4.9e-324), so it would be zero as a float
        $ratio = '-0.' . str_repeat('0', 400) . '1';

        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage(sprintf('Ratios must be zero or positive, %s given.', $ratio));

        Assert::thatRatio($ratio)->isNonNegative();
    }

    public function testThrowsExceptionForRatioNotInDecimalNotationBeforeCheckingTheSign(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Ratio must be an integer or a number in decimal notation, "-1e2" given.');

        Assert::thatRatio('-1e2')->isNonNegative();
    }

    #[TestWith(['1'])]
    #[TestWith(['25.12'])]
    #[TestWith(['.5'])]
    #[TestWith(['-1'])]
    public function testPassesForRateInDecimalNotation(string $rate): void
    {
        $this->assertSame($rate, Assert::thatRate($rate)->isInDecimalNotation()->value());
    }

    #[TestWith(['1e2'])]
    #[TestWith([' 2'])]
    #[TestWith(['1,5'])]
    public function testThrowsExceptionForRateNotInDecimalNotation(string $rate): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Rate must be a number in decimal notation, "%s" given.', $rate));

        Assert::thatRate($rate)->isInDecimalNotation();
    }

    #[TestWith(['1'])]
    #[TestWith(['0.0000000000000000001'])]
    #[TestWith(['+2.5'])]
    public function testPassesForPositiveRateWithAllItsDecimalPlaces(string $rate): void
    {
        $this->assertSame($rate, Assert::thatRate($rate)->isPositive()->value());
    }

    #[TestWith(['0'])]
    #[TestWith(['-0.00'])]
    #[TestWith(['-0.0000000000000000001'])]
    public function testThrowsExceptionForRateThatIsNotPositive(string $rate): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Rate must be positive, "%s" given.', $rate));

        Assert::thatRate($rate)->isPositive();
    }

    public function testThrowsExceptionForRateNotInDecimalNotationBeforeCheckingTheSign(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Rate must be a number in decimal notation, "-1e2" given.');

        Assert::thatRate('-1e2')->isPositive();
    }

    public function testPassesForValidRateOfProvider(): void
    {
        $this->assertSame('25.12', Assert::thatRate('25.12')->isValidRateOfProvider(Currency::of('EUR'), Currency::of('CZK'))->value());
    }

    #[TestWith(['0'])]
    #[TestWith(['1e2'])]
    public function testThrowsExchangeRateExceptionForInvalidRateOfProvider(string $rate): void
    {
        $this->expectException(ExchangeRateException::class);
        $this->expectExceptionMessage(sprintf('Exchange rate provider must return a positive number in decimal notation, "%s" given for EUR to CZK.', $rate));

        Assert::thatRate($rate)->isValidRateOfProvider(Currency::of('EUR'), Currency::of('CZK'));
    }

    #[TestWith([150])]
    #[TestWith(['150'])]
    #[TestWith(['150.00'])]
    #[TestWith(['-150.0'])]
    public function testPassesForCentsWithoutNonZeroFraction(int|string $cents): void
    {
        $this->assertSame($cents, Assert::thatCents($cents)->hasNoNonZeroFraction()->value());
    }

    #[TestWith(['1.5'])]
    #[TestWith(['-150.01'])]
    public function testThrowsExceptionForCentsWithNonZeroFraction(string $cents): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Cents must not have a non-zero fractional part, "%s" given.', $cents));

        Assert::thatCents($cents)->hasNoNonZeroFraction();
    }

    #[TestWith(['abc'])]
    #[TestWith(['1.5e3'])]
    #[TestWith(['.5'])]
    public function testThrowsExceptionForCentsNotInDecimalNotationBeforeCheckingTheFraction(string $cents): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Amount must be an integer or a number in decimal notation, "%s" given.', $cents));

        Assert::thatCents($cents)->hasNoNonZeroFraction();
    }

    #[TestWith([1.005])]
    #[TestWith([-0.0])]
    #[TestWith([PHP_FLOAT_MAX])]
    #[TestWith([-PHP_FLOAT_MIN])]
    public function testPassesForFiniteFloat(float $number): void
    {
        $this->assertSame($number, Assert::thatFloat($number)->isFinite()->value());
    }

    #[TestWith([NAN, 'NAN'])]
    #[TestWith([INF, 'INF'])]
    #[TestWith([-INF, '-INF'])]
    public function testThrowsExceptionForFloatThatIsNotFinite(float $number, string $given): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Float must be a finite number, %s given.', $given));

        Assert::thatFloat($number)->isFinite();
    }

    public function testPassesForGivenRatios(): void
    {
        $this->assertSame([1, '0.5'], Assert::thatRatios([1, '0.5'])->areGiven()->value());
    }

    public function testThrowsExceptionForNoRatios(): void
    {
        $this->expectException(NoRatiosException::class);
        $this->expectExceptionMessage('Cannot allocate money without any ratios.');

        Assert::thatRatios([])->areGiven();
    }

    /**
     * @param list<int|string> $ratios
     */
    #[TestWith([[0, '0.5']])]
    #[TestWith([['0', '0.00', 1]])]
    #[TestWith([['0', 'abc']], 'ratio not in decimal notation, which is checked by Assertions\Ratio')]
    public function testPassesForRatiosThatAreNotAllZero(array $ratios): void
    {
        $this->assertSame($ratios, Assert::thatRatios($ratios)->areNotAllZero()->value());
    }

    public function testPassesForRatiosWithANonZeroRatioBeyondTheRangeOfFloats(): void
    {
        // smaller than the smallest positive float (about 4.9e-324), so it would be zero as a float
        $ratios = [0, '0.' . str_repeat('0', 400) . '1'];

        $this->assertSame($ratios, Assert::thatRatios($ratios)->areNotAllZero()->value());
    }

    /**
     * @param list<int|string> $ratios
     */
    #[TestWith([[0, '0', '-0.00']])]
    #[TestWith([[]])]
    public function testThrowsExceptionForRatiosThatAreAllZero(array $ratios): void
    {
        $this->expectException(ZeroRatiosSumException::class);
        $this->expectExceptionMessage('Cannot allocate money when all ratios are zero.');

        Assert::thatRatios($ratios)->areNotAllZero();
    }

    #[TestWith([1])]
    #[TestWith([-1])]
    public function testPassesForNonZeroNumberOfParts(int $n): void
    {
        $this->assertSame($n, Assert::thatNumberOfParts($n)->isNonZero()->value());
    }

    public function testThrowsExceptionForZeroNumberOfParts(): void
    {
        $this->expectException(ZeroPartsException::class);
        $this->expectExceptionMessage('Cannot allocate money into zero parts.');

        Assert::thatNumberOfParts(0)->isNonZero();
    }

    #[TestWith([0])]
    #[TestWith([3])]
    public function testPassesForNonNegativeNumberOfParts(int $n): void
    {
        $this->assertSame($n, Assert::thatNumberOfParts($n)->isNonNegative()->value());
    }

    public function testThrowsExceptionForNegativeNumberOfParts(): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Number of parts must be zero or positive, -2 given.');

        Assert::thatNumberOfParts(-2)->isNonZero()->isNonNegative();
    }

    public function testPassesForAllocatedPartsThatAreAListOfIntegerCentsAddingUpToTheAmount(): void
    {
        $parts = ['3', '-1', '+0', '0'];

        $this->assertSame($parts, Assert::thatAllocatedParts($parts)->areList()->areAsManyAsRatios(4)->addUpTo('2')->value());
    }

    public function testThrowsExceptionForAllocatedPartsThatAreNotAList(): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Allocated parts must be a list in the order of the ratios, keys 1, 0 given.');

        Assert::thatAllocatedParts([1 => '1', 0 => '2'])->areList();
    }

    /**
     * @param list<string> $parts
     */
    #[TestWith([['1', '2'], 2])]
    #[TestWith([['1', '2', '3', '4'], 4])]
    public function testThrowsExceptionForAllocatedPartsNotAsManyAsRatios(array $parts, int $given): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage(sprintf('Allocated parts must be as many as the ratios (3), %d given.', $given));

        Assert::thatAllocatedParts($parts)->areAsManyAsRatios(3);
    }

    #[TestWith(['33.5', '"33.5"'])]
    #[TestWith(['33.00', '"33.00"'])]
    #[TestWith(['1e2', '"1e2"'])]
    #[TestWith(['abc', '"abc"'])]
    #[TestWith([' 33', '" 33"'])]
    #[TestWith([33, '33'])]
    #[TestWith([33.0, '33.0'])]
    #[TestWith([null, 'null'])]
    public function testThrowsExceptionForAllocatedPartsThatAreNotIntegerCents(mixed $part, string $given): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage(sprintf('Allocated parts must be cents in a numeric-string without a decimal point, %s given.', $given));

        Assert::thatAllocatedParts(['1', $part])->areIntegerCents();
    }

    public function testThrowsExceptionForAllocatedPartsNotAddingUpToTheAmount(): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Allocated parts must add up to the amount of 100 cents, 99 given.');

        Assert::thatAllocatedParts(['33', '33', '33'])->addUpTo('100');
    }

    public function testThrowsExceptionForAllocatedPartsThatAreNotIntegerCentsBeforeAddingThemUp(): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Allocated parts must be cents in a numeric-string without a decimal point, "0.5" given.');

        Assert::thatAllocatedParts(['99', '0.5', '0.5'])->addUpTo('100');
    }

    public function testPassesForIso4217CurrencyCode(): void
    {
        $this->assertSame('EUR', Assert::thatCurrencyCode('EUR')->isIso4217()->value());
    }

    #[TestWith(['EURO'])]
    #[TestWith(['eur'])]
    #[TestWith(["EUR\n"])]
    #[TestWith([''])]
    public function testThrowsExceptionForCurrencyCodeThatIsNotIso4217(string $code): void
    {
        $this->expectException(InvalidCurrencyException::class);
        $this->expectExceptionMessage(sprintf('Currency code must be a valid ISO 4217 code, "%s" given.', $code));

        Assert::thatCurrencyCode($code)->isIso4217();
    }

    public function testPassesForJsonDataWithDecimalAndCurrencyKeys(): void
    {
        $data = ['decimal' => null, 'currency' => null, 'other' => true];

        $this->assertInstanceOf(Assertions\JsonMoney::class, Assert::thatJson($data)->hasDecimalAndCurrencyKeys());
        $this->assertSame($data, Assert::thatJson($data)->hasDecimalAndCurrencyKeys()->value());
        $this->assertSame($data, Assert::thatJson($data)->value());
    }

    /**
     * @param array<mixed> $data
     */
    #[TestWith([['currency' => 'EUR']], 'missing decimal')]
    #[TestWith([['decimal' => '1.00']], 'missing currency')]
    #[TestWith([['1.00', 'EUR']], 'list')]
    public function testThrowsExceptionForJsonDataWithoutDecimalAndCurrencyKeys(array $data): void
    {
        $this->expectException(InvalidJsonException::class);
        $this->expectExceptionMessage('JSON data must contain "decimal" and "currency" keys.');

        Assert::thatJson($data)->hasDecimalAndCurrencyKeys();
    }

    #[TestWith(['1.00'])]
    #[TestWith([100])]
    public function testPassesForJsonDataWithStringOrIntegerDecimal(int|string $decimal): void
    {
        $data = ['currency' => null, 'decimal' => $decimal];

        $this->assertSame($data, Assert::thatJson($data)->hasDecimalAndCurrencyKeys()->hasStringOrIntegerDecimal()->value());
    }

    #[TestWith([1.5, 'float'])]
    #[TestWith([null, 'null'])]
    #[TestWith([['1.00'], 'array'])]
    public function testThrowsExceptionForJsonDecimalThatIsNeitherStringNorInteger(mixed $decimal, string $type): void
    {
        $this->expectException(InvalidJsonException::class);
        $this->expectExceptionMessage(sprintf('JSON decimal must be a string or an integer, %s given.', $type));

        Assert::thatJson(['decimal' => $decimal, 'currency' => 'EUR'])->hasDecimalAndCurrencyKeys()->hasStringOrIntegerDecimal();
    }

    public function testPassesForJsonDataWithNonEmptyStringCurrency(): void
    {
        $data = ['decimal' => null, 'currency' => 'EUR'];

        $this->assertSame($data, Assert::thatJson($data)->hasDecimalAndCurrencyKeys()->hasNonEmptyStringCurrency()->value());
    }

    #[TestWith([''])]
    #[TestWith([978])]
    #[TestWith([null])]
    public function testThrowsExceptionForJsonCurrencyThatIsNotNonEmptyString(mixed $currency): void
    {
        $this->expectException(InvalidJsonException::class);
        $this->expectExceptionMessage('JSON currency must be a non-empty string.');

        Assert::thatJson(['decimal' => '1.00', 'currency' => $currency])->hasDecimalAndCurrencyKeys()->hasNonEmptyStringCurrency();
    }

    public function testChecksTheJsonDecimalBeforeTheCurrencyInTheChain(): void
    {
        $this->expectException(InvalidJsonException::class);
        $this->expectExceptionMessage('JSON decimal must be a string or an integer, float given.');

        Assert::thatJson(['decimal' => 1.5, 'currency' => ''])
            ->hasDecimalAndCurrencyKeys()
            ->hasStringOrIntegerDecimal()
            ->hasNonEmptyStringCurrency();
    }

    #[TestWith(['EUR'])]
    #[TestWith([''])]
    public function testPassesForStringDefaultCurrencyInConfig(string $currency): void
    {
        $this->assertSame($currency, Assert::thatConfig($currency)->isStringDefaultCurrency()->value());
    }

    #[TestWith([978])]
    #[TestWith([['EUR']])]
    public function testThrowsExceptionForDefaultCurrencyThatIsNotString(mixed $currency): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid default currency, value must be a string.');

        Assert::thatConfig($currency)->isStringDefaultCurrency();
    }

    #[TestWith([0])]
    #[TestWith([3])]
    public function testPassesForNonNegativePrecisionOfCurrencyInConfig(int $precision): void
    {
        $this->assertSame($precision, Assert::thatConfig($precision)->isNonNegativePrecisionOf('EUR')->value());
    }

    #[TestWith([null])]
    #[TestWith(['2'])]
    #[TestWith([1.5])]
    public function testThrowsExceptionForPrecisionOfCurrencyThatIsNotInteger(mixed $precision): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid precision for currency EUR, value must be an integer.');

        Assert::thatConfig($precision)->isNonNegativePrecisionOf('EUR');
    }

    public function testThrowsExceptionForNegativePrecisionOfCurrency(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid precision for currency EUR, value must be greater than or equal to 0.');

        Assert::thatConfig(-1)->isNonNegativePrecisionOf('EUR');
    }

    #[TestWith([0])]
    #[TestWith([3])]
    public function testPassesForNonNegativeDefaultPrecisionInConfig(int $precision): void
    {
        $this->assertSame($precision, Assert::thatConfig($precision)->isNonNegativeDefaultPrecision()->value());
    }

    #[TestWith([null])]
    #[TestWith(['2'])]
    #[TestWith([1.5])]
    public function testThrowsExceptionForDefaultPrecisionThatIsNotInteger(mixed $precision): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid default precision, value must be an integer.');

        Assert::thatConfig($precision)->isNonNegativeDefaultPrecision();
    }

    public function testThrowsExceptionForNegativeDefaultPrecision(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid default precision, value must be greater than or equal to 0.');

        Assert::thatConfig(-1)->isNonNegativeDefaultPrecision();
    }

    #[TestWith([12])]
    #[TestWith([12.5])]
    #[TestWith(['12.50'])]
    #[TestWith(['1e2'])]
    public function testPassesForNumberAssignedToCast(int|float|string $number): void
    {
        $this->assertSame($number, Assert::thatCastValue($number)->isNumber()->value());
    }

    #[TestWith(['abc', '"abc"'])]
    #[TestWith([null, 'null'])]
    #[TestWith([[], 'array'])]
    public function testThrowsExceptionForValueAssignedToCastThatIsNotNumber(mixed $value, string $given): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Value must be a Money instance or a number, %s given.', $given));

        Assert::thatCastValue($value)->isNumber();
    }

    public function testPassesForCurrencyableCastCurrency(): void
    {
        $currency = Currency::of('EUR');

        $this->assertSame($currency, Assert::thatCastCurrency($currency)->isCurrencyable()->value());
    }

    #[TestWith(['EUR', 'string'])]
    #[TestWith([978, 'int'])]
    #[TestWith([null, 'null'])]
    public function testThrowsExceptionForCastCurrencyThatIsNotCurrencyable(mixed $currency, string $type): void
    {
        $this->expectException(InvalidCurrencyException::class);
        $this->expectExceptionMessage(sprintf('Currency must be a currency code or an instance of Currencyable, %s given.', $type));

        Assert::thatCastCurrency($currency)->isCurrencyable();
    }

    #[TestWith([150])]
    #[TestWith([-150])]
    #[TestWith(['+150'])]
    #[TestWith(['00150'])]
    public function testPassesForIntegerCastCents(int|string $cents): void
    {
        $this->assertSame($cents, Assert::thatCastCents($cents)->isInteger()->value());
    }

    #[TestWith(['150.00', '150.00'])]
    #[TestWith(['1.5', '1.5'])]
    #[TestWith(['1e2', '1e2'])]
    #[TestWith([' 2', ' 2'])]
    #[TestWith(["2\n", "2\n"])]
    #[TestWith(['', ''])]
    #[TestWith([1.5, '1.5'])]
    #[TestWith([150.0, '150.0'])]
    #[TestWith([null, 'null'])]
    #[TestWith([true, 'bool'])]
    public function testThrowsExceptionForCastCentsThatAreNotInteger(mixed $cents, string $given): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Cents must be an integer or a numeric-string without a decimal point, "%s" given.', $given));

        Assert::thatCastCents($cents)->isInteger();
    }

    #[TestWith(['EUR'])]
    #[TestWith(['currency'])]
    public function testPassesForGivenCastCurrency(string $currency): void
    {
        $this->assertSame($currency, Assert::thatCastCurrency($currency)->isGiven()->value());
    }

    public function testPassesForGivenCurrencyableCastCurrency(): void
    {
        $currency = Currency::of('EUR');

        $this->assertSame($currency, Assert::thatCastCurrency($currency)->isGiven()->isNonEmpty()->value());
    }

    #[TestWith([null])]
    #[TestWith([978])]
    public function testThrowsExceptionForCastCurrencyThatIsNotGiven(mixed $currency): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage('Money cast requires currency argument.');

        Assert::thatCastCurrency($currency)->isGiven();
    }

    #[TestWith(['EUR'])]
    #[TestWith(['eur'])]
    #[TestWith([' '])]
    public function testPassesForNonEmptyCastCurrency(string $currency): void
    {
        $this->assertSame($currency, Assert::thatCastCurrency($currency)->isNonEmpty()->value());
    }

    public function testThrowsExceptionForEmptyCastCurrency(): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage('Money cast currency must not be empty.');

        Assert::thatCastCurrency('')->isNonEmpty();
    }

    #[TestWith(['EUR'])]
    #[TestWith(['XYZ'])]
    public function testPassesForCastCurrencyCodeWritableAsString(string $code): void
    {
        $this->assertSame($code, Assert::thatCastCurrencyCode($code)->isWritableAsString()->value());
    }

    #[TestWith(['EURO'])]
    #[TestWith(['eur'])]
    #[TestWith(["EUR\n"])]
    #[TestWith(['EU,R'])]
    #[TestWith([''])]
    public function testThrowsExceptionForCastCurrencyCodeNotWritableAsString(string $code): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage(sprintf('Money cast currency in casts() of a model must be a three-letter currency code, "%s" given.', $code));

        Assert::thatCastCurrencyCode($code)->isWritableAsString();
    }

    #[TestWith(['currency'])]
    #[TestWith(['EUR'])]
    #[TestWith([' '])]
    public function testPassesForNonEmptyCastCurrencyColumn(string $column): void
    {
        $this->assertSame($column, Assert::thatCastCurrencyColumn($column)->isNonEmpty()->value());
    }

    public function testThrowsExceptionForEmptyCastCurrencyColumn(): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage('Money cast currency column must not be empty.');

        Assert::thatCastCurrencyColumn('')->isNonEmpty();
    }

    #[TestWith(['currency'])]
    #[TestWith(['eur'])]
    #[TestWith(['EURO'])]
    #[TestWith(["EUR\n"])]
    public function testPassesForCastCurrencyColumnWritableAsString(string $column): void
    {
        $this->assertSame($column, Assert::thatCastCurrencyColumn($column)->isNonEmpty()->isWritableAsString()->value());
    }

    #[TestWith(['EUR'])]
    #[TestWith(['XYZ'])]
    #[TestWith(['paid,currency'])]
    #[TestWith([','])]
    public function testThrowsExceptionForCastCurrencyColumnNotWritableAsString(string $column): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage(sprintf('Money cast currency column in casts() of a model must not be a three-letter uppercase code or contain a comma, "%s" given, use the cast in castUsing() of a Castable.', $column));

        Assert::thatCastCurrencyColumn($column)->isWritableAsString();
    }

    #[TestWith(['decimal'])]
    #[TestWith(['cents'])]
    public function testPassesForSupportedCastStorage(string $storage): void
    {
        $this->assertSame($storage, Assert::thatCastStorage($storage)->isSupported()->isGiven()->value());
    }

    #[TestWith(['cent'])]
    #[TestWith(['Decimal'])]
    #[TestWith(['decimal '])]
    #[TestWith([''])]
    public function testThrowsExceptionForUnsupportedCastStorage(string $storage): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage(sprintf('Money cast storage must be "decimal" or "cents", "%s" given.', $storage));

        Assert::thatCastStorage($storage)->isSupported();
    }

    public function testThrowsExceptionForCastStorageThatIsNotGiven(): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage('Money cast built by MoneyCastBuilder without a storage cannot be used in casts() of a model, use it in castUsing() of a Castable or build it by AsMoney.');

        Assert::thatCastStorage(null)->isGiven();
    }

    /**
     * @param array<string> $options
     */
    #[TestWith([[]])]
    #[TestWith([['serialize']])]
    public function testPassesForSupportedCastOptions(array $options): void
    {
        $this->assertSame($options, Assert::thatCastOptions($options)->areSupported()->value());
    }

    /**
     * @param array<string> $options
     */
    #[TestWith([['json'], 'json'])]
    #[TestWith([['Serialize'], 'Serialize'])]
    #[TestWith([['serialize', 'serialize'], 'serialize,serialize'])]
    #[TestWith([['serialize', 'json'], 'serialize,json'])]
    #[TestWith([[''], ''])]
    public function testThrowsExceptionForUnsupportedCastOptions(array $options, string $given): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage(sprintf('Money cast option after the storage must be "serialize", "%s" given.', $given));

        Assert::thatCastOptions($options)->areSupported();
    }
}
