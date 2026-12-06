<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Filament;

use JosefTraxler\LaravelMoney\Traits\CurrencyEnum;

/**
 * CurrencyEnum with the label of Filament (HasLabel), the name of the currency for the locale of the application,
 * so that the enum can be given to `Select::options()` as it is.
 *
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\Currencyable
 * @phpstan-require-implements \Filament\Support\Contracts\HasLabel
 * @phpstan-require-implements \BackedEnum
 */
trait LabeledCurrencyEnum
{
    use CurrencyEnum;

    public function getLabel(): string
    {
        return $this->getName();
    }
}
