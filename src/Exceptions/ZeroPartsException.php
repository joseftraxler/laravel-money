<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when money is allocated into zero parts, typically when the number of parts is the size
 * of an empty data set. It can be caught separately from other allocation errors.
 */
final class ZeroPartsException extends MoneyAllocationException implements ZeroDivisorException
{
    /** @internal */
    public static function becauseNumberOfPartsIsZero(): self
    {
        return new self('Cannot allocate money into zero parts.');
    }
}
