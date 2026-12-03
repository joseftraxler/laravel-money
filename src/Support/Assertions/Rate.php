<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Contracts\Currency;
use JosefTraxler\LaravelMoney\Exceptions\ExchangeRateException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;

/**
 * Assertions on an exchange rate given as a string, created by Assert::thatRate(). Methods is… check the rate
 * and return the assertion, value() returns the rate as given with the type narrowed by the checks.
 *
 * @template-covariant T of string
 *
 * @internal
 */
final class Rate
{
    /**
     * @param T $rate
     */
    public function __construct(
        private readonly string $rate,
    ) {
    }

    /**
     * A number in decimal notation accepted by bcmath (e.g. ".5" or "5.", but not "1e2" or " 2").
     *
     * @return self<T&numeric-string>
     *
     * @throws InvalidNumberException when the rate is not in decimal notation
     */
    public function isInDecimalNotation(): self
    {
        $rate = $this->rate;
        if (! Calculator::isDecimalNotation($rate)) {
            throw InvalidNumberException::becauseRateIsNotInDecimalNotation($rate);
        }
        return new self($rate);
    }

    /**
     * The rate is greater than zero with all its decimal places. The notation of the rate is checked first,
     * so any string can be given.
     *
     * @return self<T&numeric-string>
     *
     * @throws InvalidNumberException when the rate is not in decimal notation or is not positive
     */
    public function isPositive(): self
    {
        $rate = $this->isInDecimalNotation()->value();
        if (Calculator::compareDecimals($rate, '0') <= 0) {
            throw InvalidNumberException::becauseRateIsNotPositive($rate);
        }
        return new self($rate);
    }

    /**
     * The rate returned by the exchange rate provider is positive and in decimal notation, as convertWithRate()
     * requires, otherwise the provider and not the caller is reported as the cause.
     *
     * @return self<T&numeric-string>
     *
     * @throws ExchangeRateException when the rate is not a positive number in decimal notation
     */
    public function isValidRateOfProvider(Currency $from, Currency $to): self
    {
        try {
            return $this->isPositive();
        } catch (InvalidNumberException) {
            throw ExchangeRateException::becauseProviderRateIsInvalid($from, $to, $this->rate);
        }
    }

    /**
     * @return T
     */
    public function value(): string
    {
        return $this->rate;
    }
}
