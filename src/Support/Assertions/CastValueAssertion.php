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
final class CastValueAssertion
{
    /**
     * @param T $value
     */
    public function __construct(
        private readonly mixed $value,
    ) {
    }

    /**
     * A float is not accepted, because it would be rounded silently, unlike a numeric-string with the same digits.
     *
     * @return self<T&(int|numeric-string)>
     *
     * @throws InvalidNumberException when the value is not a number or is a float
     */
    public function isNumber(): self
    {
        $number = $this->value;
        if (! is_numeric($number)) {
            throw InvalidNumberException::becauseCastValueIsNeitherMoneyNorNumber($number);
        }
        if (is_float($number)) {
            throw InvalidNumberException::becauseFloatIsAssignedToCast();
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
