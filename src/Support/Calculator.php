<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Enums\RoundMode;

/**
 * Exact arithmetic on amounts in cents using bcmath. Results of multiplication and division are rounded
 * to cents by the given mode as the exact results, i.e. including their non-zero digits beyond 14 decimal places.
 *
 * @internal
 */
final class Calculator
{
    /** Number of decimal places of quotients and ratios, digits of divisors beyond them are ignored by the check for zero */
    public const int SCALE = 14;

    /**
     * Whether the string is a number in decimal notation accepted by bcmath, i.e. not e.g. "1e2" or " 2".
     *
     * @phpstan-assert-if-true numeric-string $number
     */
    public static function isDecimalNotation(string $number): bool
    {
        return preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)\z/', $number) === 1;
    }

    /**
     * Whether the string is an amount accepted by Money, i.e. an integer or a decimal number
     * with digits on both sides of the decimal point (not e.g. ".5", "5.", "1e2" or " 2").
     *
     * @phpstan-assert-if-true numeric-string $number
     */
    public static function isAmountNotation(string $number): bool
    {
        return preg_match('/^[+-]?\d+(\.\d+)?\z/', $number) === 1;
    }

    /**
     * Whether the string is an integer without a decimal point (not e.g. "150.00", "1e2" or " 2").
     *
     * @phpstan-assert-if-true numeric-string $number
     */
    public static function isIntegerNotation(string $number): bool
    {
        return preg_match('/^[+-]?\d+\z/', $number) === 1;
    }

    /**
     * Whether the number in decimal notation has non-zero digits beyond the given number of decimal places,
     * which would be lost by cutting it off (e.g. "0.999" for 2 places, but not "0.9900").
     */
    public static function hasDigitsBeyond(string $number, int $decimalPlaces): bool
    {
        return trim(substr(explode('.', $number)[1] ?? '', $decimalPlaces), '0') !== '';
    }

    /**
     * @param numeric-string $cents
     * @param numeric-string ...$addends
     * @return numeric-string
     */
    public static function add(string $cents, string ...$addends): string
    {
        foreach ($addends as $addend) {
            $cents = bcadd($cents, $addend, scale: 0);
        }
        return $cents;
    }

    /**
     * @param numeric-string $cents
     * @param numeric-string ...$subtrahends
     * @return numeric-string
     */
    public static function subtract(string $cents, string ...$subtrahends): string
    {
        foreach ($subtrahends as $subtrahend) {
            $cents = bcsub($cents, $subtrahend, scale: 0);
        }
        return $cents;
    }

    /**
     * @param numeric-string $cents
     * @param numeric-string $multiplier
     * @return numeric-string
     */
    public static function multiply(string $cents, string $multiplier, RoundMode $mode): string
    {
        // the product of integer cents has no more decimal places than the multiplier, so it is exact
        return self::round(bcmul($cents, $multiplier, self::decimalPlaces($multiplier)), $mode);
    }

    /**
     * The number in decimal notation written by bcmath with the same decimal places, i.e. with the integer part,
     * without a plus sign, a trailing decimal point and a negative zero (e.g. "0.5" for ".5", "21" for "+21."
     * and "0.00" for "-0.00").
     *
     * @param numeric-string $number
     * @return numeric-string
     */
    public static function normalizeDecimal(string $number): string
    {
        return bcadd($number, '0', self::decimalPlaces($number));
    }

    /**
     * The exact multiplier of a percentage, with two decimal places more than the percentage (e.g. "0.081" for "8.1").
     *
     * @param numeric-string $percent
     * @return numeric-string
     */
    public static function percentToMultiplier(string $percent): string
    {
        return bcdiv($percent, '100', self::decimalPlaces($percent) + 2);
    }

    /**
     * Converts cents of a currency with the given precision to cents of a currency with another precision
     * by the rate of one major unit, rounded by the mode as the exact product.
     *
     * @param numeric-string $cents
     * @param numeric-string $rate
     * @param non-negative-int $fromPrecision
     * @param non-negative-int $toPrecision
     * @return numeric-string
     */
    public static function convert(string $cents, string $rate, int $fromPrecision, int $toPrecision, RoundMode $mode): string
    {
        /** @var numeric-string&non-falsy-string $toFactor */
        $toFactor = '1' . str_repeat('0', $toPrecision);
        /** @var numeric-string&non-falsy-string $fromFactor */
        $fromFactor = '1' . str_repeat('0', $fromPrecision);
        $multiplier = bcdiv(
            bcmul($rate, $toFactor, self::decimalPlaces($rate)),
            $fromFactor,
            self::decimalPlaces($rate) + $fromPrecision,
        );
        return self::multiply($cents, $multiplier, $mode);
    }

    /**
     * @param numeric-string $cents
     * @param numeric-string $divisor must not be zero within the scale
     * @return numeric-string
     */
    public static function divide(string $cents, string $divisor, RoundMode $mode): string
    {
        $quotient = bcdiv($cents, $divisor, self::SCALE);
        $scale = self::SCALE + self::decimalPlaces($divisor);
        if (bccomp(bcmul($quotient, $divisor, $scale), $cents, $scale) === 0) {
            return self::round($quotient, $mode);
        }
        // the quotient is cut off to the scale, so a non-zero remainder is kept as a non-zero digit beyond it,
        // with which the quotient is rounded as the exact one (e.g. 1 / 10^15 up to 1 and not to 0)
        $remainderScale = self::SCALE + 1;
        $remainder = bcpow('10', (string) -$remainderScale, $remainderScale);
        return self::round(
            self::isNegative($cents) !== self::isNegative($divisor)
                ? bcsub($quotient, $remainder, $remainderScale)
                : bcadd($quotient, $remainder, $remainderScale),
            $mode,
        );
    }

    /**
     * Ratio of the amounts rounded half away from zero to the scale, without trailing zeros
     * and without the decimal point when nothing remains after it (e.g. "0.55", "1", "0.66666666666667").
     *
     * @param numeric-string $cents
     * @param numeric-string $denominator must not be zero
     * @return numeric-string
     */
    public static function ratio(string $cents, string $denominator): string
    {
        // the ratio is cut off to one more decimal place, whose digit alone decides the rounding, so it is exact;
        // bcmath gives no negative zero, so a negative ratio rounded to zero becomes "0"
        $ratio = bcround(bcdiv($cents, $denominator, self::SCALE + 1), self::SCALE, \RoundingMode::HalfAwayFromZero);
        /** @var numeric-string $trimmed */
        $trimmed = rtrim(rtrim($ratio, '0'), '.');
        return $trimmed;
    }

    /**
     * Whether the amount is exactly numerator / denominator of the total, compared without division
     * as cents × denominator = total × numerator, so no rounding is involved.
     *
     * @param numeric-string $cents
     * @param numeric-string $total
     * @param numeric-string $numerator
     * @param numeric-string $denominator must not be zero
     */
    public static function isRatio(string $cents, string $total, string $numerator, string $denominator): bool
    {
        // the products of integer cents have no more decimal places than the numbers, so they are exact
        $scale = max(self::decimalPlaces($numerator), self::decimalPlaces($denominator));
        return bccomp(bcmul($cents, $denominator, $scale), bcmul($total, $numerator, $scale), $scale) === 0;
    }

    /**
     * Remainder with the sign of the dividend.
     *
     * @param numeric-string $cents
     * @param numeric-string $divisor must not be zero
     * @return numeric-string
     */
    public static function mod(string $cents, string $divisor): string
    {
        return bcmod($cents, $divisor, scale: 0);
    }

    /**
     * @param numeric-string $a
     * @param numeric-string $b
     * @return -1|0|1
     */
    public static function compare(string $a, string $b): int
    {
        return bccomp($a, $b, scale: 0);
    }

    /**
     * Compares decimal numbers exactly, i.e. by all their decimal places (e.g. "0.001" is greater than "0").
     *
     * @param numeric-string $a
     * @param numeric-string $b
     * @return -1|0|1
     */
    public static function compareDecimals(string $a, string $b): int
    {
        return bccomp($a, $b, max(self::decimalPlaces($a), self::decimalPlaces($b)));
    }

    /**
     * @param numeric-string $cents
     * @return numeric-string
     */
    public static function absolute(string $cents): string
    {
        return self::isNegative($cents) ? bcsub('0', $cents, scale: 0) : $cents;
    }

    /**
     * @param numeric-string $cents
     * @return numeric-string
     */
    public static function negative(string $cents): string
    {
        return bcsub('0', $cents, scale: 0);
    }

    /**
     * Rounds the amount to a multiple of 10^$unit cents.
     *
     * @param numeric-string $cents
     * @param non-negative-int $unit
     * @return numeric-string
     */
    public static function roundToUnit(string $cents, int $unit, RoundMode $mode): string
    {
        $factor = bcpow('10', (string) $unit, scale: 0);
        return bcmul(self::round(bcdiv($cents, $factor, $unit), $mode), $factor, scale: 0);
    }

    /**
     * Rounds a decimal number to the given number of decimal places (e.g. "1.005" half up to 2 places as "1.01").
     *
     * @param numeric-string $number
     * @param int $decimalPlaces must not be negative
     * @return numeric-string
     */
    public static function roundToDecimalPlaces(string $number, int $decimalPlaces, RoundMode $mode): string
    {
        $factor = bcpow('10', (string) $decimalPlaces, scale: 0);
        // the number shifted by whole decimal places has no more decimal places than the number, so it is exact
        return bcdiv(self::round(bcmul($number, $factor, self::decimalPlaces($number)), $mode), $factor, $decimalPlaces);
    }

    /**
     * Rounds a decimal number to an integer.
     *
     * @param numeric-string $number
     * @return numeric-string
     */
    private static function round(string $number, RoundMode $mode): string
    {
        $negative = self::isNegative($number);
        // bcmath truncates towards zero
        $truncated = bcadd($number, '0', scale: 0);
        $fraction = rtrim(explode('.', $number)[1] ?? '', '0');

        if ($fraction === '') {
            return $truncated;
        }

        $awayFromZero = match ($mode) {
            RoundMode::Up => ! $negative,
            RoundMode::Down => $negative,
            RoundMode::TowardsZero => false,
            RoundMode::AwayFromZero => true,
            default => match (true) {
                $fraction !== '5' => $fraction[0] >= '5',
                $mode === RoundMode::HalfUp => true,
                $mode === RoundMode::HalfDown => false,
                $mode === RoundMode::HalfEven => self::isOdd($truncated),
                $mode === RoundMode::HalfOdd => ! self::isOdd($truncated),
            },
        };

        return $awayFromZero ? bcadd($truncated, $negative ? '-1' : '1', scale: 0) : $truncated;
    }

    /**
     * Whether the integer is odd by its last digit, also for a negative integer.
     */
    private static function isOdd(string $integer): bool
    {
        return (int) substr($integer, -1) % 2 === 1;
    }

    private static function decimalPlaces(string $number): int
    {
        return strlen(explode('.', $number)[1] ?? '');
    }

    /**
     * @param numeric-string $number
     */
    private static function isNegative(string $number): bool
    {
        // compared with all decimal places of the number, which may be more than the scale
        return bccomp($number, '0', strlen($number)) < 0;
    }
}
