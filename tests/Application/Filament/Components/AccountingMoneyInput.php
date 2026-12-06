<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Components;

use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;
use JosefTraxler\LaravelMoney\Money;

/**
 * A custom field writing a negative amount in parentheses, e.g. "(1,234.56)", and reading it back
 * (docs/integrations/filament.md, "Custom parsing and formatting"), otherwise as MoneyInput.
 */
final class AccountingMoneyInput extends MoneyInput
{
    protected function parseAmount(string $input, Contracts\Currency $currency): ?string
    {
        if (preg_match('/^\((.+)\)\z/', trim($input), $matches) === 1) {
            $decimal = parent::parseAmount($matches[1], $currency);

            return $decimal === null ? null : '-' . $decimal;
        }

        return parent::parseAmount($input, $currency);
    }

    protected function formatAmount(Money $money): string
    {
        return $money->isNegative()
            ? '(' . parent::formatAmount($money->absolute()) . ')'
            : parent::formatAmount($money);
    }
}
