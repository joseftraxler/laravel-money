<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Enums;

/**
 * Rounding modes of the package. Methods accepting a mode accept also the native \RoundingMode,
 * which is converted by fromNative().
 */
enum RoundMode
{
    /** Towards positive infinity */
    case Up;
    /** Towards negative infinity */
    case Down;
    /** Towards zero (truncation) */
    case TowardsZero;
    /** Away from zero */
    case AwayFromZero;
    /** To the nearest, halves away from zero */
    case HalfUp;
    /** To the nearest, halves towards zero */
    case HalfDown;
    /** To the nearest, halves to the even number */
    case HalfEven;
    /** To the nearest, halves to the odd number */
    case HalfOdd;

    /**
     * The mode equivalent to the native rounding mode of PHP.
     */
    public static function fromNative(\RoundingMode $mode): self
    {
        return match ($mode) {
            \RoundingMode::PositiveInfinity => self::Up,
            \RoundingMode::NegativeInfinity => self::Down,
            \RoundingMode::TowardsZero => self::TowardsZero,
            \RoundingMode::AwayFromZero => self::AwayFromZero,
            \RoundingMode::HalfAwayFromZero => self::HalfUp,
            \RoundingMode::HalfTowardsZero => self::HalfDown,
            \RoundingMode::HalfEven => self::HalfEven,
            \RoundingMode::HalfOdd => self::HalfOdd,
        };
    }
}
