<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * ExchangeRateProvider provides a facade for accessing the ExchangeRateProvider contract
 * within the LaravelMoney package.
 *
 * @method static numeric-string rate(\JosefTraxler\LaravelMoney\Contracts\Currency $from, \JosefTraxler\LaravelMoney\Contracts\Currency $to, ?\DateTimeInterface $date = null)
 *
 * @see \JosefTraxler\LaravelMoney\Contracts\ExchangeRateProvider
 */
class ExchangeRateProvider extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \JosefTraxler\LaravelMoney\Contracts\ExchangeRateProvider::class;
    }
}
