<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when money is allocated by ratios that are all zero, so there is no basis for
 * the allocation. It can be caught separately from other allocation errors.
 */
final class ZeroRatiosSumException extends MoneyAllocationException implements ZeroDivisorException
{
    /** @internal */
    public static function becauseAllRatiosAreZero(): self
    {
        return new self('Cannot allocate money when all ratios are zero.');
    }
}
