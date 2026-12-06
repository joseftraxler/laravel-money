<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when money is allocated without any ratios, typically when the ratios come from
 * an empty data set. It can be caught separately from other allocation errors.
 */
final class NoRatiosException extends MoneyAllocationException implements ZeroDivisorException
{
    /** @internal */
    public static function becauseNoRatiosAreGiven(): self
    {
        return new self('Cannot allocate money without any ratios.');
    }
}
