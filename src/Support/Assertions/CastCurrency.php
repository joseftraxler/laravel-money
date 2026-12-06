<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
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
final class CastCurrency
{
    /**
     * @param T $currency
     */
    public function __construct(
        private readonly mixed $currency,
    ) {
    }

    /**
     * A currency is given, i.e. the currency argument of the string notation or the code of the default currency.
     *
     * @return self<T&(string|Currencyable)>
     *
     * @throws InvalidCastException when the currency is neither a code nor Currencyable, i.e. null when there is
     *                               neither the argument nor a default currency
     */
    public function isGiven(): self
    {
        $currency = $this->currency;
        if (! is_string($currency) && ! $currency instanceof Currencyable) {
            throw InvalidCastException::becauseCurrencyIsMissing();
        }
        return new self($currency);
    }

    /**
     * Not an empty string, which the cast reads as no currency, which makes sense only for a currency column.
     *
     * @return self<T>
     *
     * @throws InvalidCastException when the currency is an empty string
     */
    public function isNonEmpty(): self
    {
        if ($this->currency === '') {
            throw InvalidCastException::becauseCurrencyIsEmpty();
        }
        return $this;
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
