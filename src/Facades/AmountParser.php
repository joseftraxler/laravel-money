<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * AmountParser provides a facade for accessing the AmountParser contract
 * within the LaravelMoney package.
 *
 * @method static numeric-string parse(string $amount, \JosefTraxler\LaravelMoney\Contracts\Currency $currency, string $locale)
 *
 * @see \JosefTraxler\LaravelMoney\Contracts\AmountParser
 */
class AmountParser extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \JosefTraxler\LaravelMoney\Contracts\AmountParser::class;
    }
}
