<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

/**
 * Assertions on cents stored in an integer column of a money cast, created by Assert::castCents().
 *
 * @internal
 */
final class CastCentsAssertion
{
    public function __construct(
        private readonly mixed $cents,
    ) {
    }

    /**
     * An integer or a string of an integer, unlike Money::fromCents() without a decimal point
     * (not e.g. "150.00", "1e2" or " 2").
     *
     * @return numeric-string
     *
     * @throws InvalidNumberException when the cents are not an integer
     */
    public function asIntegerNotation(): string
    {
        $cents = $this->cents;
        if (! is_int($cents) && ! (is_string($cents) && Calculator::isIntegerNotation($cents))) {
            throw InvalidNumberException::becauseCastCentsAreNotInteger($cents);
        }
        return (string) $cents;
    }
}
