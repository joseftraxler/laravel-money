<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when an amount is divided by zero in divide(), mod() or ratioOf().
 */
final class DivisionByZeroException extends \InvalidArgumentException implements ZeroDivisorException
{
    public static function divide(): self
    {
        return new self('Cannot divide money by zero.');
    }

    public static function mod(): self
    {
        return new self('Cannot calculate the remainder of money divided by a zero amount.');
    }

    public static function ratioOf(): self
    {
        return new self('Cannot calculate the ratio of money to a zero amount.');
    }
}
