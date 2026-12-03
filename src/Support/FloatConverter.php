<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Contracts\Multiplier;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

/**
 * Converts a float to decimal notation with 15 significant digits (DBL_DIG), which a double carries reliably,
 * e.g. "1.005" for the float 1.005, whose binary value is 1.00499…, or "0.3" for 0.1 + 0.2, whose shortest decimal
 * is 0.30000000000000004. The digits beyond the 15th are the error of the binary representation, so they are dropped,
 * and a float with more significant digits is rounded to 15 of them (e.g. "12345678901234.6" for 12345678901234.56).
 * The number is not rounded further, callers round it as they need (e.g. by Calculator::roundToDecimalPlaces()).
 *
 * @internal
 */
final class FloatConverter
{
    /**
     * The digits are rounded by sprintf() instead of var_export() or a cast to a string, which depend on the ini
     * setting serialize_precision or precision, so the result does not change with the configuration (the format %e
     * does not depend on the locale either). An exponent is expanded as a string, so the 15 significant digits
     * are padded with exact zeros (e.g. "10000000000000000000000000" for 1.0E+25).
     *
     * @return numeric-string an integer or a decimal number without trailing zeros in its fraction (e.g. "2", "0.0000001"),
     *                        zero including -0.0 as "0"
     *
     * @throws InvalidNumberException when the float is NAN or INF
     */
    public static function toDecimal(float $number): string
    {
        Assert::thatFloat($number)->isFinite();
        if ($number === 0.0) {
            return '0';
        }

        // the number is significant × 10^exponent, e.g. "1005" × 10^-3 for "1.00500000000000e+0"
        [$mantissa, $exponent] = explode('e', sprintf('%.14e', abs($number)));
        $significant = rtrim(str_replace('.', '', $mantissa), '0');
        $exponent = (int) $exponent - strlen($significant) + 1;
        $integerDigits = strlen($significant) + $exponent;

        if ($exponent >= 0) {
            $decimal = $significant . str_repeat('0', $exponent);
        } elseif ($integerDigits <= 0) {
            $decimal = '0.' . str_repeat('0', -$integerDigits) . $significant;
        } else {
            $decimal = substr_replace($significant, '.', $integerDigits, length: 0);
        }

        /** @var numeric-string */
        return ($number < 0 ? '-' : '') . $decimal;
    }

    /**
     * A float multiplier, divisor or ratio is converted to 15 significant digits without further rounding, unlike
     * a float amount, which is rounded to the currency precision; integers and strings are checked by the callers
     * as given.
     *
     * @throws InvalidNumberException when the float is NAN or INF
     */
    public static function floatToDecimal(int|float|string $number): int|string
    {
        return is_float($number) ? self::toDecimal($number) : $number;
    }

    /**
     * A Multiplier gives its multiplier, which the callers check as a string given to them.
     *
     * @throws InvalidNumberException when the float is NAN or INF
     */
    public static function multiplierToDecimal(int|float|string|Multiplier $number): int|string
    {
        return $number instanceof Multiplier ? $number->getMultiplier() : self::floatToDecimal($number);
    }
}
