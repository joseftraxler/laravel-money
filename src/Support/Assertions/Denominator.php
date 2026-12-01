<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\DivisionByZeroException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * Assertions on the denominator of a ratio compared by isRatioOf() given as an integer or a string, created by
 * Assert::thatDenominator(). Methods is… check the denominator and return the assertion, value() returns
 * the denominator as given with the type narrowed by the checks.
 *
 * @template-covariant T
 *
 * @internal
 */
final class Denominator
{
    /**
     * @param T&(int|string) $denominator
     */
    public function __construct(
        private readonly int|string $denominator,
    ) {
    }

    /**
     * An integer or a number in decimal notation accepted by bcmath (e.g. ".5" or "5.", but not "1e2" or " 2").
     *
     * @return self<T&(int|numeric-string)>
     *
     * @throws InvalidNumberException when the denominator is not in decimal notation
     */
    public function isInDecimalNotation(): self
    {
        $denominator = $this->denominator;
        if (! is_int($denominator) && ! Calculator::isDecimalNotation($denominator)) {
            throw InvalidNumberException::becauseDenominatorIsNotInDecimalNotation($denominator);
        }
        return new self($denominator);
    }

    /**
     * The notation of the denominator is checked first, so any string can be given.
     *
     * @return self<T>
     *
     * @throws InvalidNumberException when the denominator is not in decimal notation
     * @throws DivisionByZeroException when the denominator is zero
     */
    public function isNonZero(): self
    {
        $denominator = (string) $this->isInDecimalNotation()->value();
        // compared with all decimal places of the denominator, as the ratio is compared exactly without any scale
        if (bccomp($denominator, '0', strlen($denominator)) === 0) {
            throw DivisionByZeroException::becauseDenominatorIsZero();
        }
        return $this;
    }

    /**
     * @return T&(int|string)
     */
    public function value(): int|string
    {
        return $this->denominator;
    }
}
