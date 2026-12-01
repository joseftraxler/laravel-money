<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Exceptions\ZeroPartsException;
use JosefTraxler\LaravelMoney\Support\Assert;

/**
 * Assertions on the number of parts of an allocation, created by Assert::thatNumberOfParts(). Methods is… check
 * the number and return the assertion, value() returns the number as given.
 *
 * @template-covariant T of int
 *
 * @internal
 */
final class NumberOfPartsAssertion
{
    /**
     * @param T $n
     */
    public function __construct(
        private readonly int $n,
    ) {
    }

    /**
     * @return self<T>
     *
     * @throws ZeroPartsException when the number of parts is zero
     */
    public function isNonZero(): self
    {
        if ($this->n === 0) {
            throw ZeroPartsException::becauseNumberOfPartsIsZero();
        }
        return $this;
    }

    /**
     * @return self<T>
     *
     * @throws MoneyAllocationException when the number of parts is negative
     */
    public function isNonNegative(): self
    {
        if ($this->n < 0) {
            throw MoneyAllocationException::becauseNumberOfPartsIsNegative($this->n);
        }
        return $this;
    }

    /**
     * @return T
     */
    public function value(): int
    {
        return $this->n;
    }
}
