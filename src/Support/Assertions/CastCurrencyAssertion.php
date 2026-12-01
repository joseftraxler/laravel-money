<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Support\Assert;

/**
 * Assertions on the currency of a money cast, i.e. the currency of its definition or a value of its currency column,
 * created by Assert::thatCastCurrency(). Methods is… check the currency and return the assertion, value() returns
 * the currency as given with the type narrowed by the checks.
 *
 * @template-covariant T
 *
 * @internal
 */
final class CastCurrencyAssertion
{
    /**
     * @param T $currency
     */
    public function __construct(
        private readonly mixed $currency,
    ) {
    }

    /**
     * @return self<T&Currencyable>
     *
     * @throws InvalidCurrencyException when the currency is not an instance of Currencyable
     */
    public function isCurrencyable(): self
    {
        $currency = $this->currency;
        if (! $currency instanceof Currencyable) {
            throw InvalidCurrencyException::becauseCurrencyIsNeitherCodeNorCurrencyable($currency);
        }
        return new self($currency);
    }

    /**
     * @return T
     */
    public function value(): mixed
    {
        return $this->currency;
    }
}
