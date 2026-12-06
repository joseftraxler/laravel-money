<?php

declare(strict_types=1);

namespace Tests\Examples;

use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Traits\CurrencyEnum;

/**
 * An enum of currencies implementing Currencyable by the trait CurrencyEnum.
 */
enum TestExampleTraitCurrencyEnum: string implements Currencyable
{
    use CurrencyEnum;

    case EUR = 'EUR';
    case CZK = 'CZK';
    case GBP = 'GBP';
    case CHF = 'CHF';
    case JPY = 'JPY';
    case BHD = 'BHD';
    case XAA = 'XAA';
}
