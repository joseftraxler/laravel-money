<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

/**
 * Assertions on a value other than money assigned to a money cast, created by Assert::castValue().
 *
 * @internal
 */
final class CastValueAssertion
{
    public function __construct(
        private readonly mixed $value,
    ) {
    }

    /**
     * A float is rejected, because it would be rounded silently, unlike a numeric-string with the same digits.
     *
     * @return int|numeric-string
     *
     * @throws InvalidNumberException when the value is not a number or is a float
     */
    public function asNumber(): int|string
    {
        $number = $this->value;
        if (! is_numeric($number)) {
            throw InvalidNumberException::becauseCastValueIsNeitherMoneyNorNumber($number);
        }
        if (is_float($number)) {
            throw InvalidNumberException::becauseFloatIsAssignedToCast();
        }
        return $number;
    }
}
