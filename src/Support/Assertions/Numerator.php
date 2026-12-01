<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * Assertions on the numerator of a ratio compared by isRatioOf() given as an integer or a string, created by
 * Assert::thatNumerator(). Methods is… check the numerator and return the assertion, value() returns the numerator
 * as given with the type narrowed by the checks.
 *
 * @template-covariant T
 *
 * @internal
 */
final class Numerator
{
    /**
     * @param T&(int|string) $numerator
     */
    public function __construct(
        private readonly int|string $numerator,
    ) {
    }

    /**
     * An integer or a number in decimal notation accepted by bcmath (e.g. ".5" or "5.", but not "1e2" or " 2").
     *
     * @return self<T&(int|numeric-string)>
     *
     * @throws InvalidNumberException when the numerator is not in decimal notation
     */
    public function isInDecimalNotation(): self
    {
        $numerator = $this->numerator;
        if (! is_int($numerator) && ! Calculator::isDecimalNotation($numerator)) {
            throw InvalidNumberException::becauseNumeratorIsNotInDecimalNotation($numerator);
        }
        return new self($numerator);
    }

    /**
     * @return T&(int|string)
     */
    public function value(): int|string
    {
        return $this->numerator;
    }
}
