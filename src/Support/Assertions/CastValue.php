<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;

/**
 * Assertions on a value other than money assigned to a money cast, created by Assert::thatCastValue(). Methods is…
 * check the value and return the assertion, value() returns the value as given with the type narrowed by the checks.
 *
 * @template-covariant T
 *
 * @internal
 */
final class CastValue
{
    /**
     * @param T $value
     */
    public function __construct(
        private readonly mixed $value,
    ) {
    }

    /**
     * An integer, a float or a numeric-string, the notation of a string and the finiteness of a float are checked
     * by the cast (e.g. a decimal cast with a fixed currency rounds a float like Money::fromDecimal(), a cents cast
     * rejects it).
     *
     * @return self<T&(int|float|numeric-string)>
     *
     * @throws InvalidNumberException when the value is not a number
     */
    public function isNumber(): self
    {
        $number = $this->value;
        if (! is_numeric($number)) {
            throw InvalidNumberException::becauseCastValueIsNeitherMoneyNorNumber($number);
        }
        return new self($number);
    }

    /**
     * @return T
     */
    public function value(): mixed
    {
        return $this->value;
    }
}
