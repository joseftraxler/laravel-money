<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Facades\MoneyFormatter;
use JosefTraxler\LaravelMoney\Formatters;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\TestWith;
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

    #[TestWith(['12345678901234567.89', 'EUR', 'en', '€12,345,678,901,234,567.89', '12,345,678,901,234,567.89'])]
    #[TestWith(['-12345678901234567.89', 'EUR', 'en', '-€12,345,678,901,234,567.89', '-12,345,678,901,234,567.89'], 'negative')]
    #[TestWith(['-12345678901234567.89', 'CZK', 'cs_CZ', "-12\u{00A0}345\u{00A0}678\u{00A0}901\u{00A0}234\u{00A0}567,89\u{00A0}Kč", "-12\u{00A0}345\u{00A0}678\u{00A0}901\u{00A0}234\u{00A0}567,89"], 'currency after the amount')]
    // de_DE instead of de_CH, whose grouping apostrophe depends on the version of ICU
    #[TestWith(['9007199254740993.01', 'EUR', 'de_DE', "9.007.199.254.740.993,01\u{00A0}€", '9.007.199.254.740.993,01'], 'integer beyond 2^53')]
    #[TestWith(['123456789012345678901234567890.12', 'INR', 'en_IN', '₹1,23,45,67,89,01,23,45,67,89,01,23,45,67,890.12', '1,23,45,67,89,01,23,45,67,89,01,23,45,67,890.12'], 'Indian grouping')]
    #[TestWith(['-1234567890123456.78', 'EGP', 'ar_EG', "\u{061C}-\u{200F}١٬٢٣٤٬٥٦٧٬٨٩٠٬١٢٣٬٤٥٦٫٧٨\u{00A0}ج.م.\u{200F}", "\u{061C}-١٬٢٣٤٬٥٦٧٬٨٩٠٬١٢٣٬٤٥٦٫٧٨"], 'Arabic-Indic digits and directional marks')]
    #[TestWith(['98765432109876543210', 'JPY', 'ja_JP', '￥98,765,432,109,876,543,210', '98,765,432,109,876,543,210'], 'zero precision')]
    #[TestWith(['1234567890123456.789', 'BHD', 'en', "BHD\u{00A0}1,234,567,890,123,456.789", '1,234,567,890,123,456.789'], 'three decimal places')]
    #[TestWith(['0.07', 'USD', 'en', '$0.07', '0.07'], 'amount below one')]
    #[TestWith(['-0.07', 'USD', 'en', '-$0.07', '-0.07'], 'negative amount below one')]
    #[TestWith(['0.29', 'USD', 'en_US@cf=account', '$0.29', '0.29'], 'accounting format')]
    #[TestWith(['-12345678901234567.89', 'USD', 'en_US@cf=account', '($12,345,678,901,234,567.89)', '-12,345,678,901,234,567.89'], 'negative accounting format')]
    public function testFormatsAmountsExactly(string $decimal, string $currency, string $locale, string $expected, string $expectedAmount): void
    {
        $money = Money::fromDecimal($decimal, $currency);

        $this->assertSame($expected, $money->toHumanReadable($locale));
        $this->assertSame($expectedAmount, $money->toHumanReadableAmount($locale));
    }

    #[TestWith(['1234.5', '€1,234.50', '1,234.50'], 'another count of decimal places than the precision')]
    #[TestWith(['+12.34', '€12.34', '12.34'], 'plus sign')]
    #[TestWith([' 12.34', '€12.34', '12.34'], 'leading whitespace')]
    #[TestWith(['0012.34', '€12.34', '12.34'], 'leading zeros')]
    #[TestWith(['-0012.34', '-€12.34', '-12.34'], 'negative with leading zeros')]
    public function testFormatsADecimalNotInTheNormalizedFormOfMoney(string $decimal, string $expected, string $expectedAmount): void
    {
        $money = $this->createStub(Contracts\Money::class);
        $money->method('getDecimal')->willReturn($decimal);
        $money->method('getCurrency')->willReturn(Currency::of('EUR'));

        $this->assertSame($expected, MoneyFormatter::humanReadable($money, 'en'));
        $this->assertSame($expectedAmount, MoneyFormatter::humanReadableAmount($money, 'en'));
    }

    private static function nbsp(string $string): string
    {
        return str_replace(' ', "\u{00A0}", $string);
    }

    public function testFormatsMoneyWithThePrecisionOfTheConfiguration(): void
    {
        $this->app->make('config')->set('money.currencies.XAH.precision', 3);

        $this->assertSame(self::nbsp('XAH 1,234.500'), Money::fromDecimal('1234.5', 'XAH')->toHumanReadable('en'));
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

    #[TestWith(['0.001', 'EUR', '€0.001'], 'more decimal places than the currency')]
    #[TestWith(['-1.005', 'EUR', '-€1.005'], 'negative')]
    #[TestWith(['-0.001', 'EUR', '-€0.001'], 'negative below one')]
    #[TestWith(['0012345678901234567.891', 'EUR', '€12,345,678,901,234,567.891'], 'large with leading zeros')]
    #[TestWith(['9223372036854775809.5', 'JPY', '¥9,223,372,036,854,775,809.5'], 'zero precision beyond 2^63')]
    public function testFormatsDecimalWithAllItsDecimalPlaces(string $decimal, string $currency, string $expected): void
    {
        $formatted = Formatters\MoneyFormatter::humanReadableDecimal($decimal, Currency::of($currency));

        $this->assertSame($expected, $formatted);
    }

    public function testFormatsDecimalWithAllItsDecimalPlacesInGivenLocale(): void
    {
        $formatted = Formatters\MoneyFormatter::humanReadableDecimal('0.001', Currency::of('EUR'), 'cs');

        $this->assertSame(self::nbsp('0,001 €'), $formatted);
    }

    public function testFormatsDecimalsWithDifferentCountsOfDecimalPlaces(): void
    {
        $this->assertSame('€0.001', Formatters\MoneyFormatter::humanReadableDecimal('0.001', Currency::of('EUR')));
        $this->assertSame('€0.0001', Formatters\MoneyFormatter::humanReadableDecimal('0.0001', Currency::of('EUR')));
    }

    public function testGivesTheFormattersOfTheLocaleAndTheCurrencyToASubclass(): void
    {
        $formatter = new class () extends Formatters\MoneyFormatter {
            public function humanReadable(Contracts\Money $money, ?string $locale = null): string
            {
                return (string) self::currencyFormatter($locale, $money->getCurrency())->format(1234.5);
            }

            public function humanReadableAmount(Contracts\Money $money, ?string $locale = null): string
            {
                return (string) self::decimalFormatter($locale, $money->getCurrency())->format(1234.5);
            }
        };

        $this->assertSame('€1,234.50', $formatter->humanReadable(Money::EUR(1), 'en'));
        $this->assertSame('1,234.500', $formatter->humanReadableAmount(Money::BHD(1), 'en'));
    }
}
