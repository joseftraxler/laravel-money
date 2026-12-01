<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use JosefTraxler\LaravelMoney\Contracts\Currency;
use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;
use JosefTraxler\LaravelMoney\Support\FloatConverter;

/**
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\Money
 */
trait MoneyNormalizer
{
    /**
     * @return numeric-string
     *
     * @throws InvalidNumberException when the amount is not a number in decimal notation, a float amount is NAN or INF
     *                                or a string amount has non-zero digits beyond the currency precision
     */
    private static function normalizeAmountInMajorUnit(
        string|float|int $amountInMajorUnit,
        Currency $currency,
    ): string {
        $precision = $currency->getPrecision();
        $normalized = self::normalizeAmount($amountInMajorUnit, $precision);
        // zeros beyond the precision (e.g. "0.9900" from a DECIMAL(10,4) column) do not change the amount,
        // other digits would be lost; floats are rounded to the precision instead
        if (is_string($amountInMajorUnit)) {
            Assert::thatAmount($amountInMajorUnit)->hasNoNonZeroDigitsBeyond($precision);
        }
        return $normalized;
    }

    /**
     * @param numeric-string $decimal
     * @return numeric-string
     */
    private static function decimalToCents(string $decimal): string
    {
        $numbers = str_replace(['.', '-'], '', $decimal);
        $value = ltrim($numbers, '0');
        if ($value === '') {
            return '0';
        }
        $sign = $decimal[0] === '-' ? '-' : '';
        /** @phpstan-ignore return.type */
        return $sign . $value;
    }

    /**
     * @return numeric-string
     *
     * @throws InvalidNumberException when the cents are not a number in decimal notation or have a non-zero fractional part
     */
    private static function centsToDecimal(int|string $cents, int $precision): string
    {
        $normalized = self::normalizeAmount($cents, precision: 0);
        // zeros in the fraction (e.g. "150.00" from a DECIMAL column) do not change the amount, other digits would be lost
        Assert::thatCents($cents)->hasNoNonZeroFraction();
        if ($precision === 0) {
            return $normalized;
        }
        $sign = $normalized[0] === '-' ? '-' : '';
        $digits = ltrim($normalized, '-');
        if (strlen($digits) < $precision + 1) {
            $digits = str_pad($digits, $precision + 1, '0', STR_PAD_LEFT);
        }

        /** @var numeric-string */
        return $sign . substr_replace($digits, '.', strlen($digits) - $precision, length: 0);
    }

    /**
     * @return numeric-string
     *
     * @throws InvalidNumberException when the amount is not a number in decimal notation or a float amount is NAN or INF
     */
    private static function normalizeAmount(int|float|string $amount, int $precision): string
    {
        if (is_int($amount)) {
            // converted exactly, formatting through a float would lose digits of integers beyond 2^53
            $amount = (string) $amount;
        } elseif (is_float($amount)) {
            // floats are used with 15 significant digits and rounded half up to the currency precision, not by their
            // binary values (1.005 as 1.01, although it is 1.00499…), the result then goes through the string
            // normalization below (e.g. "-0.00" becomes "0.00")
            $amount = Calculator::roundToDecimalPlaces(FloatConverter::toDecimal($amount), $precision, RoundMode::HalfUp);
        }

        $amount = Assert::thatAmount($amount)->isInDecimalNotation()->value();

        $parts = explode('.', ltrim($amount, '+'));

        $sign = str_starts_with($parts[0], '-') ? '-' : '';
        $parts[0] = ltrim(ltrim($parts[0], '-'), '0');
        if ($parts[0] === '') {
            $parts[0] = '0';
        }
        $parts[0] = $sign . $parts[0];

        /** @var array{0: numeric-string, 1?: numeric-string} $parts */

        if ($precision === 0) {
            // converts negative zero to positive zero
            if ($parts[0] === '-0') {
                return '0';
            }
            return $parts[0];
        }
        $parts[1] ??= '0';

        $parts[1] = match (true) {
            strlen($parts[1]) === $precision => $parts[1],
            strlen($parts[1]) > $precision => substr($parts[1], 0, $precision),
            default => str_pad($parts[1], $precision, '0', STR_PAD_RIGHT),
        };

        // converts negative zero to positive zero
        if (trim($parts[0] . $parts[1], '0') === '-') {
            $parts[0] = '0';
        }

        /** @phpstan-ignore-next-line return.type */
        return $parts[0] . '.' . $parts[1];
    }
}
