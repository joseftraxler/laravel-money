<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * Assertions on a multiplier given as an integer or a string, created by Assert::thatMultiplier(). Methods is… check
 * the multiplier and return the assertion, value() returns the multiplier as given with the type narrowed by the checks.
 *
 * @template-covariant T
 *
 * @internal
 */
final class MultiplierAssertion
{
    /**
     * @param T&(int|string) $multiplier
     */
    public function __construct(
        private readonly int|string $multiplier,
    ) {
    }

    /**
     * An integer or a number in decimal notation accepted by bcmath (e.g. ".5" or "5.", but not "1e2" or " 2").
     *
     * @return self<T&(int|numeric-string)>
     *
     * @throws InvalidNumberException when the multiplier is not in decimal notation
     */
    public function isInDecimalNotation(): self
    {
        $multiplier = $this->multiplier;
        if (! is_int($multiplier) && ! Calculator::isDecimalNotation($multiplier)) {
            throw InvalidNumberException::becauseMultiplierIsNotInDecimalNotation($multiplier);
        }
        return new self($multiplier);
    }

    /**
     * @return T&(int|string)
     */
    public function value(): int|string
    {
        return $this->multiplier;
    }
}
