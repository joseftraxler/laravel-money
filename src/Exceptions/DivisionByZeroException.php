<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when an amount is divided by zero in divide().
 */
final class DivisionByZeroException extends \InvalidArgumentException implements ZeroDivisorException
{
    public static function divide(): self
    {
        return new self('Cannot divide money by zero.');
    }
}
