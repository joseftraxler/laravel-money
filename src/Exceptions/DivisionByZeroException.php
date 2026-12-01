<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when an amount is divided by zero in divide(), mod() or ratioOf().
 */
final class DivisionByZeroException extends \InvalidArgumentException implements ZeroDivisorException
{
    public static function becauseDivisorIsZero(): self
    {
        return new self('Cannot divide money by zero.');
    }

    public static function becauseRemainderDivisorIsZero(): self
    {
        return new self('Cannot calculate the remainder of money divided by a zero amount.');
    }

    public static function becauseRatioDenominatorIsZero(): self
    {
        return new self('Cannot calculate the ratio of money to a zero amount.');
    }
}
