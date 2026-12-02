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
final class Amount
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
     * A decimal created by a parser from a localized amount (e.g. "12.345" from "12,345 €") is in decimal notation
     * without non-zero digits beyond the precision. The exceptions report the amount as given and as parsed,
     * so that a wrong decimal of a custom parser can be told from a wrong input.
     *
     * @param string $parsedFrom the localized amount given to the parser
     * @return self<T&(int|numeric-string)>
     *
     * @throws InvalidNumberException when the decimal is not in decimal notation
     *                                or has non-zero digits beyond the precision
     */
    public function isParsedWithinPrecision(int $precision, string $parsedFrom): self
    {
        $amount = $this->amount;
        if (! is_int($amount) && ! Calculator::isAmountNotation($amount)) {
            throw InvalidNumberException::becauseParsedAmountIsNotInDecimalNotation($parsedFrom, $amount);
        }
        if (Calculator::hasDigitsBeyond((string) $amount, $precision)) {
            throw InvalidNumberException::becauseParsedAmountHasNonZeroDigitsBeyondPrecision($parsedFrom, (string) $amount, $precision);
        }
        return new self($amount);
    }

    /**
     * @return T&(int|string)
     */
    public function value(): int|string
    {
        return $this->amount;
    }
}
