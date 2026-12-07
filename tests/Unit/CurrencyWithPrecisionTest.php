<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Support\CurrencyWithPrecision;
use Tests\TestCase;

/**
 * The currency with another precision, by which MoneyInput and the rule MoneyAmount with a locale read an input
 * with more decimal places than the currency for the message of the validation; the parser uses only its code
 * and precision.
 */
final class CurrencyWithPrecisionTest extends TestCase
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
