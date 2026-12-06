<?php

declare(strict_types=1);

namespace Tests\Examples;

use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Traits\CurrencyEnum;

/**
 * An enum using the trait CurrencyEnum with values that are not ISO 4217 codes.
 */
enum TestExampleInvalidCurrencyEnum: string implements Currencyable
{
    use CurrencyEnum;

    case Euro = 'EURO';
    case Eur = 'eur';
}
