<?php

declare(strict_types=1);

namespace Tests\Application\Filament\Enums;

use Filament\Support\Contracts\HasLabel;
use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Integrations\Filament\LabeledCurrencyEnum;

/**
 * An enum of currencies with the label of Filament (docs/integrations/filament.md, "The currency").
 */
enum LabeledCurrency: string implements Currencyable, HasLabel
{
    use LabeledCurrencyEnum;

    case CZK = 'CZK';
    case EUR = 'EUR';
    case JPY = 'JPY';
}
