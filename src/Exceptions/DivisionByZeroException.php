<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when an amount is divided by zero in divide(), mod(), ratioOf() or isRatioOf().
 */
final class DivisionByZeroException extends \InvalidArgumentException implements ZeroDivisorException
{
    /** @internal */
    public static function becauseDivisorIsZero(): self
    {
        return new self('Cannot divide money by zero.');
    }

    /** @internal */
    public static function becauseRemainderDivisorIsZero(): self
    {
        return new self('Cannot calculate the remainder of money divided by a zero amount.');
    }

    /** @internal */
    public static function becauseRatioDenominatorIsZero(): self
    {
        return new self('Cannot calculate the ratio of money to a zero amount.');
    }

    /** @internal */
    public static function becauseDenominatorIsZero(): self
    {
        return new self('Cannot compare the ratio of money with a ratio whose denominator is zero.');
    }
}
