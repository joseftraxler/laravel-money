<?php

declare(strict_types=1);

namespace Tests\Examples;

use JosefTraxler\LaravelMoney\Casts\AsMoney;
use JosefTraxler\LaravelMoney\Money;

/**
 * The casts of TestExampleModel built by AsMoney and a cast serialized to the decimal.
 *
 * @property Money $fee
 */
class TestExampleBuilderModel extends TestExampleModel
{
    protected function casts(): array
    {
        return [
            'price_eur' => AsMoney::inDecimal()->withCurrency('EUR'),
            'paid' => AsMoney::inDecimal()->withCurrencyColumn('paid_currency'),
            'paid_currency' => 'string',
            'paid_in_cents' => AsMoney::inCents()->withCurrencyColumn('paid_in_cents_currency'),
            'paid_in_cents_currency' => TestExampleCurrencyEnum::class,
            'fee' => AsMoney::inCents()->serializedAsDecimal()->withCurrency(TestExampleCurrencyEnum::USD),
        ];
    }
}
