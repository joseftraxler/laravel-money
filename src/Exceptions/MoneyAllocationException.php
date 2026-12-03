<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when money cannot be allocated because of invalid input or an invalid result of the bound allocator.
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

    /** @internal */
    public static function becauseAllocatedPartIsNotIntegerCents(mixed $part): self
    {
        return new self(sprintf(
            'Allocated parts must be cents in a numeric-string without a decimal point, %s given.',
            match (true) {
                is_string($part) => '"' . $part . '"',
                is_int($part), is_float($part) => var_export($part, return: true),
                default => get_debug_type($part),
            },
        ));
    }

    /**
     * @param list<array-key> $keys
     *
     * @internal
     */
    public static function becauseAllocatedPartsAreNotList(array $keys): self
    {
        return new self(sprintf('Allocated parts must be a list in the order of the ratios, keys %s given.', implode(', ', $keys)));
    }

    /** @internal */
    public static function becauseNumberOfAllocatedPartsDiffersFromRatios(int $parts, int $ratios): self
    {
        return new self(sprintf('Allocated parts must be as many as the ratios (%d), %d given.', $ratios, $parts));
    }

    /** @internal */
    public static function becauseAllocatedPartsDoNotAddUpToAmount(string $sum, string $cents): self
    {
        return new self(sprintf('Allocated parts must add up to the amount of %s cents, %s given.', $cents, $sum));
    }
}
