<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

/**
 * Assertions on a float converted to a decimal number, created by Assert::thatFloat(). Methods is… check the float
 * and return the assertion, value() returns the float as given.
 *
 * @template-covariant T of float
 *
 * @internal
 */
final class FloatNumber
{
    /**
     * @param T $number
     */
    public function __construct(
        private readonly float $number,
    ) {
    }

    /**
     * A float other than NAN and INF, which have no decimal value.
     *
     * @return self<T>
     *
     * @throws InvalidNumberException when the float is NAN or INF
     */
    public function isFinite(): self
    {
        if (! is_finite($this->number)) {
            throw InvalidNumberException::becauseFloatIsNotFinite($this->number);
        }
        return $this;
    }

    /**
     * @return T
     */
    public function value(): float
    {
        return $this->number;
    }
}
