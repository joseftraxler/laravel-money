<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyAllocationException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * Assertions on a ratio of an allocation given as an integer or a string, created by Assert::thatRatio().
 * Methods is… check the ratio and return the assertion, value() returns the ratio as given with the type
 * narrowed by the checks.
 *
 * @template-covariant T
 *
 * @internal
 */
final class RatioAssertion
{
    /**
     * @param T&(int|string) $ratio
     */
    public function __construct(
        private readonly int|string $ratio,
    ) {
    }

    /**
     * An integer or a number in decimal notation accepted by bcmath (e.g. ".5" or "5.", but not "1e2" or " 2").
     *
     * @return self<T&(int|numeric-string)>
     *
     * @throws InvalidNumberException when the ratio is not in decimal notation
     */
    public function isInDecimalNotation(): self
    {
        $ratio = $this->ratio;
        if (! is_int($ratio) && ! Calculator::isDecimalNotation($ratio)) {
            throw InvalidNumberException::becauseRatioIsNotInDecimalNotation($ratio);
        }
        return new self($ratio);
    }

    /**
     * The notation of the ratio is checked first, so any string can be given.
     *
     * @return self<T>
     *
     * @throws InvalidNumberException when the ratio is not in decimal notation
     * @throws MoneyAllocationException when the ratio is negative
     */
    public function isNonNegative(): self
    {
        $ratio = (string) $this->isInDecimalNotation()->value();
        // compared with all decimal places of the ratio, so e.g. "-0.00" is not negative
        if (str_starts_with($ratio, '-') && bccomp($ratio, '0', strlen($ratio)) !== 0) {
            throw MoneyAllocationException::becauseRatioIsNegative($this->ratio);
        }
        return $this;
    }

    /**
     * @return T&(int|string)
     */
    public function value(): int|string
    {
        return $this->ratio;
    }
}
