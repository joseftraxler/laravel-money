<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

use JosefTraxler\LaravelMoney\Contracts\Currency;
use JosefTraxler\LaravelMoney\Contracts\ExchangeRateProvider;

/**
 * Thrown when money cannot be converted by convertTo(), because no exchange rate provider is bound or the bound provider
 * returns an invalid rate. An exception of the provider, e.g. when it knows no rate, is passed through unchanged.
 */
final class ExchangeRateException extends \RuntimeException implements MoneyException
{
    /** @internal */
    public static function becauseNoProviderIsBound(Currency $from, Currency $to): self
    {
        return new self(sprintf(
            'No exchange rate provider is bound to convert %s to %s. Bind an implementation of %s in the service container,'
            . ' e.g. in the register() method of AppServiceProvider, or give the rate to convertWithRate().',
            $from->getCode(),
            $to->getCode(),
            ExchangeRateProvider::class,
        ));
    }

    /** @internal */
    public static function becauseProviderRateIsInvalid(Currency $from, Currency $to, string $rate): self
    {
        return new self(sprintf(
            'Exchange rate provider must return a positive number in decimal notation, "%s" given for %s to %s.',
            $rate,
            $from->getCode(),
            $to->getCode(),
        ));
    }
}
