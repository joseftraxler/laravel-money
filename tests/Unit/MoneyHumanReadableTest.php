<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Facades\MoneyFormatter;
use JosefTraxler\LaravelMoney\Money;
use Tests\Examples\TestExampleCurrencyEnum;
use Tests\TestCase;

final class MoneyHumanReadableTest extends TestCase
{
    public function testPrintsHumanReadableMoney(): void
    {
        $this->assertSame('€100.00', Money::EUR(100)->toHumanReadable());
        $this->assertSame('100.00', Money::EUR(100)->toHumanReadableAmount());
        $this->assertSame('€', Money::EUR(100)->toHumanReadableCurrency());

        $this->assertSame('¥100', Money::JPY(100)->toHumanReadable());
        $this->assertSame('100', Money::JPY(100)->toHumanReadableAmount());
        $this->assertSame('¥', Money::JPY(100)->toHumanReadableCurrency());

        $this->assertSame('$0.00', Money::USD(0)->toHumanReadable());
        $this->assertSame('0.00', Money::USD(0)->toHumanReadableAmount());
        $this->assertSame('$', Money::USD(0)->toHumanReadableCurrency());

        $this->assertSame(self::nbsp('CZK 0.00'), Money::CZK(0)->toHumanReadable());
        $this->assertSame('0.00', Money::CZK(0)->toHumanReadableAmount());
        $this->assertSame('CZK', Money::CZK(0)->toHumanReadableCurrency());
    }

    public function testPrintsHumanReadableMoneyInSpecificLocale(): void
    {
        $this->assertSame(self::nbsp('100,00 €'), Money::EUR(100)->toHumanReadable('cs_CZ'));
        $this->assertSame('100,00', Money::EUR(100)->toHumanReadableAmount('cs_CZ'));
        $this->assertSame('€', Money::EUR(100)->toHumanReadableCurrency('cs_CZ'));

        $this->assertSame(self::nbsp('100 JP¥'), Money::JPY(100)->toHumanReadable('cs_CZ'));
        $this->assertSame('100', Money::JPY(100)->toHumanReadableAmount('cs_CZ'));
        $this->assertSame('JP¥', Money::JPY(100)->toHumanReadableCurrency('cs_CZ'));

        $this->assertSame(self::nbsp('0,00 US$'), Money::USD(0)->toHumanReadable('cs_CZ'));
        $this->assertSame('0,00', Money::USD(0)->toHumanReadableAmount('cs_CZ'));
        $this->assertSame('US$', Money::USD(0)->toHumanReadableCurrency('cs_CZ'));

        $this->assertSame(self::nbsp('0,00 Kč'), Money::CZK(0)->toHumanReadable('cs_CZ'));
        $this->assertSame('0,00', Money::CZK(0)->toHumanReadableAmount('cs_CZ'));
        $this->assertSame('Kč', Money::CZK(0)->toHumanReadableCurrency('cs_CZ'));

        $czk = Money::CZK(1234567.89);
        $this->assertSame(self::nbsp('1 234 567,89 Kč'), $czk->toHumanReadable('cs_CZ'));
        $this->assertSame(self::nbsp('1 234 567,89'), $czk->toHumanReadableAmount('cs_CZ'));
        $this->assertSame(self::nbsp('1 234 567,89 Kč'), $czk->toHumanReadable('cs'));
        $this->assertSame(self::nbsp('1 234 567,89'), $czk->toHumanReadableAmount('cs'));
        $this->assertSame(self::nbsp('CZK 1,234,567.89'), $czk->toHumanReadable('en'));
        $this->assertSame('1,234,567.89', $czk->toHumanReadableAmount('en'));

        $this->assertSame('-₩1,234,567', Money::KRW(-1234567)->toHumanReadable('ko_KR'));
        $this->assertSame('-1,234,567', Money::KRW(-1234567)->toHumanReadableAmount('ko_KR'));
    }

    private static function nbsp(string $string): string
    {
        return str_replace(' ', "\u{00A0}", $string);
    }

    public function testConvertsToHumanReadableString(): void
    {
        $this->assertSame('€100.00', (string) Money::EUR(100));
        $this->assertSame('€100.00', Money::EUR(100)->toHtml());
    }

    public function testFormatsTheSymbolOfACurrency(): void
    {
        $this->assertSame('€', MoneyFormatter::humanReadableCurrency(Currency::of('EUR')));
        $this->assertSame('Kč', MoneyFormatter::humanReadableCurrency(TestExampleCurrencyEnum::CZK, 'cs_CZ'));
    }
}
