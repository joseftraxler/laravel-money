<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * Assertions on an amount given as an integer or a string, created by Assert::thatAmount(). Numbers in other roles
 * have their own entry points (e.g. Assert::thatDivisor()), because their rules and exceptions differ.
 * Methods is… and has… check the amount and return the assertion, value() returns the amount as given
 * with the type narrowed by the checks.
 *
 * @template-covariant T
 *
 * @internal
 */
final class AmountAssertion
{
    /**
     * @param T&(int|string) $amount
     */
    public function __construct(
        private readonly int|string $amount,
    ) {
    }

    /**
     * An integer or a decimal number with digits on both sides of the decimal point (not e.g. ".5", "5.", "1e2" or " 2").
     *
     * @return self<T&(int|numeric-string)>
     *
     * @throws InvalidNumberException when the amount is not in decimal notation
     */
    public function isInDecimalNotation(): self
    {
        $amount = $this->amount;
        if (! is_int($amount) && ! Calculator::isAmountNotation($amount)) {
            throw InvalidNumberException::becauseAmountIsNotInDecimalNotation($amount);
        }
        return new self($amount);
    }

    /**
     * Zeros beyond the precision (e.g. "0.9900" for 2 places) do not change the amount, other digits would be lost.
     * The notation of the amount is checked first, so any string can be given.
     *
     * @param string|null $givenAs the original form of the amount reported by the exception, e.g. as the user typed it
     * @return self<T>
     *
     * @throws InvalidNumberException when the amount is not in decimal notation
     *                                or has non-zero digits beyond the precision
     */
    public function hasNoNonZeroDigitsBeyond(int $precision, ?string $givenAs = null): self
    {
        $amount = (string) $this->isInDecimalNotation()->value();
        if (Calculator::hasDigitsBeyond($amount, $precision)) {
            throw InvalidNumberException::becauseAmountHasNonZeroDigitsBeyondPrecision($givenAs ?? $amount, $precision);
        }
        return $this;
    }

    /**
     * @return T&(int|string)
     */
    public function value(): int|string
    {
        return $this->amount;
    }
}
