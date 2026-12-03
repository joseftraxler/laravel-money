<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Enums\RoundMode;
use JosefTraxler\LaravelMoney\Exceptions\ExchangeRateException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

interface MoneyConversion
{
    /**
     * Converts the amount to another currency by the given rate of one unit of this currency in the target currency
     * (e.g. Money::EUR('100.00')->convertWithRate('CZK', '25.12') gives 2512.00 CZK). The exact product is rounded
     * to the precision of the target currency by the mode, as in multiply(). An amount in the target currency
     * is returned as it is, the rate is only validated.
     *
     * @param Currencyable|non-empty-string $currency
     * @param numeric-string $rate a positive number in decimal notation
     *
     * @throws InvalidNumberException when the rate is not in decimal notation (e.g. "1e2") or is not positive
     * @throws InvalidCurrencyException when the currency code is not a three-letter code
     */
    public function convertWithRate(Currencyable|string $currency, string $rate, RoundMode $mode = RoundMode::HalfUp): static;

    /**
     * Converts the amount to another currency by the rate of the bound ExchangeRateProvider on the date (null
     * for the current rate, a provider without historical rates ignores the date), rounded half up as in multiply().
     * For another rounding mode, give the rate of the provider to convertWithRate(). An amount in the target currency
     * is returned as it is without asking the provider. An exception of the provider, e.g. when it knows no rate,
     * is passed through unchanged.
     *
     * @param Currencyable|non-empty-string $currency
     *
     * @throws ExchangeRateException when no provider is bound or the provider returns an invalid rate
     * @throws InvalidCurrencyException when the currency code is not a three-letter code
     */
    public function convertTo(Currencyable|string $currency, ?\DateTimeInterface $date = null): static;
}
