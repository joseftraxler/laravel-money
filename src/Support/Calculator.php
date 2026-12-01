<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Enums\RoundMode;

/**
 * Exact arithmetic on amounts in cents using bcmath. Results of multiplication and division
 * are calculated with 14 decimal places (further digits are cut off) and rounded to cents by the given mode.
 *
 * @internal
 */
final class Calculator
{
    /** Number of decimal places of intermediate results of multiplication and division */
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
        return trim(substr(explode('.', $number, limit: 2)[1] ?? '', $decimalPlaces), '0') !== '';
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
        return self::round(bcmul($cents, $multiplier, self::SCALE), $mode);
    }

    /**
     * @param numeric-string $cents
     * @param numeric-string $divisor must not be zero within the scale
     * @return numeric-string
     */
    public static function divide(string $cents, string $divisor, RoundMode $mode): string
    {
        return self::round(bcdiv($cents, $divisor, self::SCALE), $mode);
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
        if ($unit === 0) {
            return $cents;
        }
        $factor = bcpow('10', (string) $unit, scale: 0);
        return bcmul(self::round(bcdiv($cents, $factor, $unit), $mode), $factor, scale: 0);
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
        $fraction = rtrim(explode('.', $number, limit: 2)[1] ?? '', '0');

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
                $mode === RoundMode::HalfEven => (int) substr($truncated, -1) % 2 === 1,
                $mode === RoundMode::HalfOdd => (int) substr($truncated, -1) % 2 === 0,
            },
        };

        return $awayFromZero ? bcadd($truncated, $negative ? '-1' : '1', scale: 0) : $truncated;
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
