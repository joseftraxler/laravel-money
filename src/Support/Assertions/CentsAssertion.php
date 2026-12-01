<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * Assertions on cents given as an integer or a string to Money::fromCents(), created by Assert::thatCents().
 * Methods has… check the cents and return the assertion, value() returns the cents as given.
 *
 * @template-covariant T of int|string
 *
 * @internal
 */
final class CentsAssertion
{
    /**
     * @param T $cents
     */
    public function __construct(
        private readonly int|string $cents,
    ) {
    }

    /**
     * Zeros in the fraction (e.g. "150.00" from a DECIMAL column) do not change the cents, other digits would be lost.
     * The notation of the cents is checked first by the rule of amounts, as Money::fromCents() does, so any string
     * can be given.
     *
     * @return self<T>
     *
     * @throws InvalidNumberException when the cents are not in decimal notation or have a non-zero fractional part
     */
    public function hasNoNonZeroFraction(): self
    {
        $cents = Assert::thatAmount((string) $this->cents)->isInDecimalNotation()->value();
        if (Calculator::hasDigitsBeyond($cents, decimalPlaces: 0)) {
            throw InvalidNumberException::becauseCentsHaveNonZeroFraction($cents);
        }
        return $this;
    }

    /**
     * @return T
     */
    public function value(): int|string
    {
        return $this->cents;
    }
}
