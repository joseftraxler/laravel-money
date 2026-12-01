<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroPartsException;

/**
 * Assertions on the number of parts of an allocation, created by Assert::numberOfParts().
 *
 * @internal
 */
final class NumberOfPartsAssertion
{
    public function __construct(
        private readonly int $n,
    ) {
    }

    /**
     * @throws ZeroPartsException when the number of parts is zero
     */
    public function isNonZero(): void
    {
        if ($this->n === 0) {
            throw ZeroPartsException::becauseNumberOfPartsIsZero();
        }
    }

    /**
     * @throws MoneyAllocationException when the number of parts is negative
     */
    public function isNonNegative(): void
    {
        if ($this->n < 0) {
            throw MoneyAllocationException::becauseNumberOfPartsIsNegative($this->n);
        }
    }
}
