<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * Assertions on a divisor given as an integer or a string, created by Assert::thatDivisor(). Methods is… check
 * the divisor and return the assertion, value() returns the divisor as given with the type narrowed by the checks.
 *
 * @template-covariant T
 *
 * @internal
 */
final class DivisorAssertion
{
    /**
     * @param T&(int|string) $divisor
     */
    public function __construct(
        private readonly int|string $divisor,
    ) {
    }

    /**
     * An integer or a number in decimal notation accepted by bcmath (e.g. ".5" or "5.", but not "1e2" or " 2").
     *
     * @return self<T&(int|numeric-string)>
     *
     * @throws InvalidNumberException when the divisor is not in decimal notation
     */
    public function isInDecimalNotation(): self
    {
        $divisor = $this->divisor;
        if (! is_int($divisor) && ! Calculator::isDecimalNotation($divisor)) {
            throw InvalidNumberException::becauseDivisorIsNotInDecimalNotation($divisor);
        }
        return new self($divisor);
    }

    /**
     * The divisor is not zero within the scale of the calculation, digits beyond it are ignored by the division,
     * so they make no divisor non-zero. The notation of the divisor is checked first, so any string can be given.
     *
     * @return self<T>
     *
     * @throws InvalidNumberException when the divisor is not in decimal notation
     * @throws DivisionByZeroException when the divisor is zero
     */
    public function isNonZero(): self
    {
        $divisor = (string) $this->isInDecimalNotation()->value();
        if (bccomp($divisor, '0', Calculator::SCALE) === 0) {
            throw DivisionByZeroException::becauseDivisorIsZero();
        }
        return $this;
    }

    /**
     * @return T&(int|string)
     */
    public function value(): int|string
    {
        return $this->divisor;
    }
}
