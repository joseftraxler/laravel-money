<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

/**
 * Gives exchange rates for Money::convertTo(). The package binds no provider with rates, an application binds its own.
 * The returned rate is checked, it must be a positive number in decimal notation.
 */
interface ExchangeRateProvider
{
    /**
     * The rate of one unit of the source currency in the target currency on the date, null for the current rate
     * (today). A provider without historical rates ignores the date. When it knows no rate, it throws an exception
     * of its own, which convertTo() passes through.
     *
     * @return numeric-string
     */
    public function rate(Currency $from, Currency $to, ?\DateTimeInterface $date = null): string;
}
