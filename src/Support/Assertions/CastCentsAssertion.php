<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * Assertions on cents stored in an integer column of a money cast, created by Assert::thatCastCents(). Methods is…
 * check the cents and return the assertion, value() returns the cents as given with the type narrowed by the checks.
 *
 * @template-covariant T
 *
 * @internal
 */
final class CastCentsAssertion
{
    /**
     * @param T $cents
     */
    public function __construct(
        private readonly mixed $cents,
    ) {
    }

    /**
     * An integer or a string of an integer, unlike Money::fromCents() without a decimal point
     * (not e.g. "150.00", "1e2" or " 2").
     *
     * @return self<T&(int|numeric-string)>
     *
     * @throws InvalidNumberException when the cents are not an integer
     */
    public function isInteger(): self
    {
        $cents = $this->cents;
        if (! is_int($cents) && ! (is_string($cents) && Calculator::isIntegerNotation($cents))) {
            throw InvalidNumberException::becauseCastCentsAreNotInteger($cents);
        }
        return new self($cents);
    }

    /**
     * @return T
     */
    public function value(): mixed
    {
        return $this->cents;
    }
}
