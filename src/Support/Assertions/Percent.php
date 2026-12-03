<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * Assertions on a percentage given as an integer or a string, created by Assert::thatPercent(). Methods is… check
 * the percentage and return the assertion, value() returns the percentage as given with the type narrowed
 * by the checks.
 *
 * @template-covariant T
 *
 * @internal
 */
final class Percent
{
    /**
     * @param T&(int|string) $percent
     */
    public function __construct(
        private readonly int|string $percent,
    ) {
    }

    /**
     * An integer or a number in decimal notation accepted by bcmath (e.g. ".5" or "5.", but not "1e2" or " 2").
     *
     * @return self<T&(int|numeric-string)>
     *
     * @throws InvalidNumberException when the percentage is not in decimal notation
     */
    public function isInDecimalNotation(): self
    {
        $percent = $this->percent;
        if (! is_int($percent) && ! Calculator::isDecimalNotation($percent)) {
            throw InvalidNumberException::becausePercentIsNotInDecimalNotation($percent);
        }
        return new self($percent);
    }

    /**
     * @return T&(int|string)
     */
    public function value(): int|string
    {
        return $this->percent;
    }
}
