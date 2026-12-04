<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Integrations\Filament\CurrencyWithPrecision;

/**
 * The currency with another precision, by which MoneyInput reads an input with more decimal places than the currency
 * for the message of the validation; the parser uses only its code and precision.
 */
final class CurrencyWithPrecisionTest extends FilamentTestCase
{
    public function testIsTheCurrencyWithAnotherPrecision(): void
    {
        $currency = new CurrencyWithPrecision(Currency::of('EUR'), precision: 7);

        $this->assertSame('EUR', $currency->getCode());
        $this->assertSame(7, $currency->getPrecision());
        $this->assertSame('EUR', (string) $currency);
        $this->assertTrue($currency->equals('eur'));
        $this->assertTrue($currency->equals(Currency::of('EUR')));
        $this->assertFalse($currency->equals('USD'));
    }
}
