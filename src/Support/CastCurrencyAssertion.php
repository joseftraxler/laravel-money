<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;

/**
 * Assertions on the currency of a money cast, i.e. the currency of its definition or a value of its currency column,
 * created by Assert::castCurrency().
 *
 * @internal
 */
final class CastCurrencyAssertion
{
    public function __construct(
        private readonly mixed $currency,
    ) {
    }

    /**
     * @throws InvalidCurrencyException when the currency is not an instance of Currencyable
     */
    public function asCurrencyable(): Currencyable
    {
        $currency = $this->currency;
        if (! $currency instanceof Currencyable) {
            throw InvalidCurrencyException::becauseCurrencyIsNeitherCodeNorCurrencyable($currency);
        }
        return $currency;
    }
}
