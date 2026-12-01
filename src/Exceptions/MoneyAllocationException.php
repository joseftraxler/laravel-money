<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when money cannot be allocated because of invalid input.
 */
class MoneyAllocationException extends \InvalidArgumentException implements MoneyException
{
    /** @internal */
    public static function becauseRatioIsNegative(int|string $ratio): self
    {
        return new self(sprintf('Ratios must be zero or positive, %s given.', $ratio));
    }

    /** @internal */
    public static function becauseNumberOfPartsIsNegative(int $n): self
    {
        return new self(sprintf('Number of parts must be zero or positive, %d given.', $n));
    }
}
