<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Components;

use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;
use JosefTraxler\LaravelMoney\Money;

/**
 * A custom field writing and reading the decimal after the mark "subclass", e.g. "subclass 12.50", without the bound
 * parser and formatter, to tell which of them the field uses.
 */
final class MarkedMoneyInput extends MoneyInput
{
    protected function parseAmount(string $input, Contracts\Currency $currency): ?string
    {
        return preg_match('/^subclass (.+)\z/', $input, $matches) === 1 ? $matches[1] : null;
    }

    protected function formatAmount(Money $money): string
    {
        return 'subclass ' . $money->getDecimal();
    }
}
