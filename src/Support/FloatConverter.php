<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

/**
 * Converts a float to the number it represents in decimal notation, i.e. to the shortest decimal number that converts
 * back to the same float (e.g. "1.005" for the float 1.005, whose binary value is 1.00499…, or "0.30000000000000004"
 * for 0.1 + 0.2). The number is not rounded, callers round it as they need (e.g. by Calculator::roundToDecimalPlaces()).
 *
 * @internal
 */
final class FloatConverter
{
    /**
     * The shortest digits are found with sprintf() instead of var_export() or a cast to a string, which depend
     * on the ini setting serialize_precision or precision, so the result does not change with the configuration.
     * An exponent is expanded as a string, so the number is exact (e.g. "10000000000000000000000000" for 1.0E+25).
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

        $sign = $number < 0 ? '-' : '';
        $number = abs($number);
        // the fewest significant digits that convert back to the same float, 17 do it always;
        // the number is digits × 10^exponent, e.g. "1005" × 10^-3 for "1.005e+0", trailing zeros are cut off below;
        // a normal float is within half of the unit of the 15th significant digit of its shortest digits (DBL_DIG),
        // so the nearest 15 digits are the shortest ones padded with zeros when they have at most 15 digits,
        // subnormal floats have fewer bits and may need fewer digits, so they are searched from one digit
        for ($decimalPlaces = $number >= PHP_FLOAT_MIN ? 14 : 0; ; $decimalPlaces++) {
            [$mantissa, $exponent] = explode('e', sprintf('%.' . $decimalPlaces . 'e', $number));
            /** @var numeric-string $digits */
            $digits = str_replace('.', '', $mantissa);
            $exponent = (int) $exponent - $decimalPlaces;
            $nearest = (float) ($digits . 'e' . $exponent);
            if ($nearest === $number) {
                break;
            }
            // the nearest digits may miss the float while their neighbour on the other side of it does not, because
            // the interval of numbers converted to a power of two is twice as wide above it as below it
            // (e.g. 6.189700196426902E+26 for 2^89, whose nearest 16 digits are 6.189700196426901E+26)
            $digits = bcadd($digits, $nearest < $number ? '1' : '-1', scale: 0);
            if ((float) ($digits . 'e' . $exponent) === $number) {
                break;
            }
        }
        $significant = rtrim($digits, '0');
        $exponent += strlen($digits) - strlen($significant);
        $integerDigits = strlen($significant) + $exponent;

        if ($exponent >= 0) {
            $decimal = $significant . str_repeat('0', $exponent);
        } elseif ($integerDigits <= 0) {
            $decimal = '0.' . str_repeat('0', -$integerDigits) . $significant;
        } else {
            $decimal = substr_replace($significant, '.', $integerDigits, length: 0);
        }

        /** @var numeric-string */
        return $sign . $decimal;
    }
}
