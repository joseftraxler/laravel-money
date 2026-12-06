<?php

declare(strict_types=1);

namespace Tests\Examples;

use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Support\Assert;

use function PHPStan\Testing\assertType;

/**
 * Code analysed by PHPStan, never executed, so that it fails when value() of an assertion stops returning
 * the value as given with the type narrowed by the checks in the chain.
 */
final class TestExampleAssertTypes
{
    /**
     * @param list<int|string> $ratios
     * @param array<mixed> $data
     */
    public static function narrowsTheTypeOfTheValue(
        Money $money,
        int|string $number,
        string $string,
        int $integer,
        mixed $mixed,
        array $ratios,
        array $data,
        ?int $precision,
    ): void {
        assertType(Money::class, Assert::that($money)->hasSameCurrencyAs($money)->value());
        assertType('int|string', Assert::thatAmount($number)->value());
        assertType('int|numeric-string', Assert::thatAmount($number)->isInDecimalNotation()->value());
        assertType('numeric-string', Assert::thatAmount($string)->isInDecimalNotation()->hasNoNonZeroDigitsBeyond(2)->value());
        assertType('int', Assert::thatAmount($integer)->isInDecimalNotation()->value());
        assertType('int|numeric-string', Assert::thatMultiplier($number)->isInDecimalNotation()->value());
        assertType('int|numeric-string', Assert::thatDivisor($number)->isInDecimalNotation()->isNonZero()->value());
        assertType('int|numeric-string', Assert::thatNumerator($number)->isInDecimalNotation()->value());
        assertType('int|numeric-string', Assert::thatDenominator($number)->isInDecimalNotation()->isNonZero()->value());
        assertType('int|numeric-string', Assert::thatRatio($number)->isInDecimalNotation()->isNonNegative()->value());
        assertType('int|string', Assert::thatCents($number)->hasNoNonZeroFraction()->value());
        assertType('non-empty-list<int|string>', Assert::thatRatios($ratios)->areGiven()->areNotAllZero()->value());
        assertType('int', Assert::thatNumberOfParts($integer)->isNonZero()->isNonNegative()->value());
        assertType('string', Assert::thatCurrencyCode($string)->isIso4217()->value());
        assertType(
            'array{decimal: int|string, currency: non-empty-string}',
            Assert::thatJson($data)->hasDecimalAndCurrencyKeys()->hasStringOrIntegerDecimal()->hasNonEmptyStringCurrency()->value(),
        );
        assertType('string', Assert::thatConfig($mixed)->isStringDefaultCurrency()->value());
        assertType('int<0, max>', Assert::thatConfig($precision)->isNonNegativePrecisionOf('EUR')->value());
        assertType('int<0, max>', Assert::thatConfig($precision)->isNonNegativeDefaultPrecision()->value());
        assertType('float|int|numeric-string', Assert::thatCastValue($mixed)->isNumber()->value());
        assertType('int|numeric-string', Assert::thatCastCents($mixed)->isInteger()->value());
        assertType(Currencyable::class, Assert::thatCastCurrency($mixed)->isCurrencyable()->value());
    }
}
