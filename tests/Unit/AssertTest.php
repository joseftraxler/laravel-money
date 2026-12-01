<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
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

    #[TestWith([0])]
    #[TestWith([2])]
    #[TestWith(['0.5'])]
    #[TestWith(['-0.00'])]
    public function testPassesForNonNegativeRatio(int|string $ratio): void
    {
        Assert::that($ratio)->isNonNegativeRatio();

        $this->addToAssertionCount(1);
    }

    #[TestWith([-1, '-1'])]
    #[TestWith(['-0.01', '-0.01'])]
    public function testThrowsExceptionForNegativeRatio(int|string $ratio, string $given): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage(sprintf('Ratios must be zero or positive, %s given.', $given));

        Assert::that($ratio)->isNonNegativeRatio();
    }

    public function testThrowsExceptionForRatioNotInDecimalNotationBeforeCheckingTheSign(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Ratio must be an integer or a number in decimal notation, "-1e2" given.');

        Assert::that('-1e2')->isNonNegativeRatio();
    }

    #[TestWith(['1'])]
    #[TestWith(['150'])]
    public function testPassesForNonZeroSumOfRatios(string $sum): void
    {
        Assert::that($sum)->isNonZeroSumOfRatios();

        $this->addToAssertionCount(1);
    }

    public function testThrowsExceptionForZeroSumOfRatios(): void
    {
        $this->expectException(ZeroRatiosSumException::class);
        $this->expectExceptionMessage('Cannot allocate money when all ratios are zero.');

        Assert::that('0')->isNonZeroSumOfRatios();
    }


    #[TestWith([1])]
    #[TestWith([-1])]
    public function testPassesForNonZeroNumberOfParts(int $n): void
    {
        Assert::numberOfParts($n)->isNonZero();

        $this->addToAssertionCount(1);
    }

    public function testThrowsExceptionForZeroNumberOfParts(): void
    {
        $this->expectException(ZeroPartsException::class);
        $this->expectExceptionMessage('Cannot allocate money into zero parts.');

        Assert::numberOfParts(0)->isNonZero();
    }

    #[TestWith([0])]
    #[TestWith([3])]
    public function testPassesForNonNegativeNumberOfParts(int $n): void
    {
        Assert::numberOfParts($n)->isNonNegative();

        $this->addToAssertionCount(1);
    }

    public function testThrowsExceptionForNegativeNumberOfParts(): void
    {
        $this->expectException(MoneyAllocationException::class);
        $this->expectExceptionMessage('Number of parts must be zero or positive, -2 given.');

        Assert::numberOfParts(-2)->isNonNegative();
    }

    public function testReturnsNonEmptyRatios(): void
    {
        $this->assertSame([1, '0.5'], Assert::ratios([1, '0.5'])->asNonEmpty());
    }

    public function testThrowsExceptionForNoRatios(): void
    {
        $this->expectException(NoRatiosException::class);
        $this->expectExceptionMessage('Cannot allocate money without any ratios.');

        Assert::ratios([])->asNonEmpty();
    }

    public function testPassesForIso4217CurrencyCode(): void
    {
        Assert::currencyCode('EUR')->isIso4217();

        $this->addToAssertionCount(1);
    }

    #[TestWith(['EURO'])]
    #[TestWith(['eur'])]
    #[TestWith(["EUR\n"])]
    #[TestWith([''])]
    public function testThrowsExceptionForCurrencyCodeThatIsNotIso4217(string $code): void
    {
        $this->expectException(InvalidCurrencyException::class);
        $this->expectExceptionMessage(sprintf('Currency code must be a valid ISO 4217 code, "%s" given.', $code));

        Assert::currencyCode($code)->isIso4217();
    }

    public function testPassesForJsonDataWithDecimalAndCurrencyKeys(): void
    {
        Assert::json(['decimal' => null, 'currency' => null])->hasDecimalAndCurrencyKeys();

        $this->addToAssertionCount(1);
    }

    #[TestWith([['currency' => 'EUR']], 'missing decimal')]
    #[TestWith([['decimal' => '1.00']], 'missing currency')]
    #[TestWith([['1.00', 'EUR']], 'list')]
    public function testThrowsExceptionForJsonDataWithoutDecimalAndCurrencyKeys(array $data): void
    {
        $this->expectException(InvalidJsonException::class);
        $this->expectExceptionMessage('JSON data must contain "decimal" and "currency" keys.');

        Assert::json($data)->hasDecimalAndCurrencyKeys();
    }

    #[TestWith(['1.00'])]
    #[TestWith([100])]
    public function testReturnsStringOrIntegerJsonDecimal(int|string $decimal): void
    {
        $this->assertSame($decimal, Assert::json(['decimal' => $decimal])->asStringOrIntegerDecimal());
    }

    #[TestWith([1.5, 'float'])]
    #[TestWith([null, 'null'])]
    #[TestWith([['1.00'], 'array'])]
    public function testThrowsExceptionForJsonDecimalThatIsNeitherStringNorInteger(mixed $decimal, string $type): void
    {
        $this->expectException(InvalidJsonException::class);
        $this->expectExceptionMessage(sprintf('JSON decimal must be a string or an integer, %s given.', $type));

        Assert::json(['decimal' => $decimal])->asStringOrIntegerDecimal();
    }

    public function testReturnsNonEmptyStringJsonCurrency(): void
    {
        $this->assertSame('EUR', Assert::json(['currency' => 'EUR'])->asNonEmptyStringCurrency());
    }

    #[TestWith([''])]
    #[TestWith([978])]
    #[TestWith([null])]
    public function testThrowsExceptionForJsonCurrencyThatIsNotNonEmptyString(mixed $currency): void
    {
        $this->expectException(InvalidJsonException::class);
        $this->expectExceptionMessage('JSON currency must be a non-empty string.');

        Assert::json(['currency' => $currency])->asNonEmptyStringCurrency();
    }

    #[TestWith(['EUR'])]
    #[TestWith([''])]
    public function testReturnsDefaultCurrencyCodeFromConfig(string $code): void
    {
        $this->assertSame($code, Assert::config($code)->asDefaultCurrencyCode());
    }

    #[TestWith([978])]
    #[TestWith([['EUR']])]
    public function testThrowsExceptionForDefaultCurrencyCodeThatIsNotString(mixed $code): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid default currency, value must be a string.');

        Assert::config($code)->asDefaultCurrencyCode();
    }

    #[TestWith([0, 0])]
    #[TestWith([3, 3])]
    #[TestWith(['2', 2])]
    public function testReturnsNonNegativePrecisionOfCurrencyFromConfig(int|string $precision, int $expected): void
    {
        $this->assertSame($expected, Assert::config($precision)->asNonNegativePrecisionOf('EUR'));
    }

    #[TestWith(['abc'])]
    #[TestWith(['1.5'])]
    #[TestWith([1.5])]
    #[TestWith([null])]
    public function testThrowsExceptionForPrecisionOfCurrencyThatIsNotInteger(mixed $precision): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid precision for currency EUR, value must be an integer.');

        Assert::config($precision)->asNonNegativePrecisionOf('EUR');
    }

    #[TestWith([-1])]
    #[TestWith(['-1'])]
    public function testThrowsExceptionForNegativePrecisionOfCurrency(int|string $precision): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid precision for currency EUR, value must be greater than or equal to 0.');

        Assert::config($precision)->asNonNegativePrecisionOf('EUR');
    }

    #[TestWith([0, 0])]
    #[TestWith([3, 3])]
    #[TestWith(['2', 2])]
    public function testReturnsNonNegativeDefaultPrecisionFromConfig(int|string $precision, int $expected): void
    {
        $this->assertSame($expected, Assert::config($precision)->asNonNegativeDefaultPrecision());
    }

    #[TestWith(['abc'])]
    #[TestWith([1.5])]
    #[TestWith([null])]
    public function testThrowsExceptionForDefaultPrecisionThatIsNotInteger(mixed $precision): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid default precision, value must be an integer.');

        Assert::config($precision)->asNonNegativeDefaultPrecision();
    }

    #[TestWith([-1])]
    #[TestWith(['-1'])]
    public function testThrowsExceptionForNegativeDefaultPrecision(int|string $precision): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid default precision, value must be greater than or equal to 0.');

        Assert::config($precision)->asNonNegativeDefaultPrecision();
    }

    #[TestWith([12])]
    #[TestWith(['12.50'])]
    #[TestWith(['1e2'])]
    public function testReturnsNumberAssignedToCast(int|string $number): void
    {
        $this->assertSame($number, Assert::castValue($number)->asNumber());
    }

    #[TestWith(['abc', '"abc"'])]
    #[TestWith([null, 'null'])]
    #[TestWith([[], 'array'])]
    public function testThrowsExceptionForValueAssignedToCastThatIsNotNumber(mixed $value, string $given): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage(sprintf('Value must be a Money instance or a number, %s given.', $given));

        Assert::castValue($value)->asNumber();
    }

    public function testThrowsExceptionForFloatAssignedToCast(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Float amount cannot be assigned to a money cast');

        Assert::castValue(12.5)->asNumber();
    }

    public function testReturnsCastCurrencyAsCurrencyable(): void
    {
        $currency = Currency::of('EUR');

        $this->assertSame($currency, Assert::castCurrency($currency)->asCurrencyable());
    }

    #[TestWith(['EUR', 'string'])]
    #[TestWith([978, 'int'])]
    #[TestWith([null, 'null'])]
    public function testThrowsExceptionForCastCurrencyThatIsNotCurrencyable(mixed $currency, string $type): void
    {
        $this->expectException(InvalidCurrencyException::class);
        $this->expectExceptionMessage(sprintf('Currency must be a currency code or an instance of Currencyable, %s given.', $type));

        Assert::castCurrency($currency)->asCurrencyable();
    }

    #[TestWith([150, '150'])]
    #[TestWith([-150, '-150'])]
    #[TestWith(['+150', '+150'])]
    #[TestWith(['00150', '00150'])]
    public function testReturnsCastCentsInIntegerNotationAsString(int|string $cents, string $expected): void
    {
        $this->assertSame($expected, Assert::castCents($cents)->asIntegerNotation());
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

        Assert::castCents($cents)->asIntegerNotation();
    }
}
