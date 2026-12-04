<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyException;
use JosefTraxler\LaravelMoney\Facades\AmountParser as AmountParserFacade;
use JosefTraxler\LaravelMoney\Facades\MoneyFormatter as MoneyFormatterFacade;
use JosefTraxler\LaravelMoney\Formatters\MoneyFormatter;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Parsers\AmountParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleMoney;
use Tests\Stubs\FakeAmountParser;
use Tests\TestCase;

final class MoneyFromHumanReadableTest extends TestCase
{
    private Contracts\AmountParser $parser;
    private Contracts\MoneyFormatter $formatter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = AmountParserFacade::getFacadeRoot();
        $this->formatter = MoneyFormatterFacade::getFacadeRoot();
    }

    protected function tearDown(): void
    {
        $this->app->setLocale('en_US');
        AmountParserFacade::swap($this->parser);
        MoneyFormatterFacade::swap($this->formatter);
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, non-empty-string, string, numeric-string}>
     */
    public static function dataParsesLocalizedAmountsProvider(): iterable
    {
        yield 'cs_CZ with a space' => ['1 234,56', 'CZK', 'cs_CZ', '1234.56'];
        yield 'cs_CZ with a non-breaking space' => ["1\u{00A0}234,56", 'CZK', 'cs_CZ', '1234.56'];
        yield 'cs_CZ with a narrow non-breaking space' => ["1\u{202F}234,56", 'CZK', 'cs_CZ', '1234.56'];
        yield 'cs_CZ without grouping' => ['1234,5', 'CZK', 'cs_CZ', '1234.50'];
        yield 'cs_CZ integer' => ['10', 'CZK', 'cs_CZ', '10.00'];
        yield 'cs_CZ negative' => ['-1 234,56', 'CZK', 'cs_CZ', '-1234.56'];
        yield 'cs_CZ with surrounding whitespace' => ['  1 234,56 ', 'CZK', 'cs_CZ', '1234.56'];
        yield 'de_DE' => ['1.234.567,89', 'EUR', 'de_DE', '1234567.89'];
        yield 'de_CH with a typographic apostrophe' => ['1’234.50', 'CHF', 'de_CH', '1234.50'];
        yield 'de_CH with an apostrophe' => ["1'234.50", 'CHF', 'de_CH', '1234.50'];
        yield 'fr_FR' => ["1\u{202F}234,56", 'EUR', 'fr_FR', '1234.56'];
        yield 'en_US' => ['1,234.56', 'USD', 'en_US', '1234.56'];
        yield 'en_US with a plus sign' => ['+1,234.56', 'USD', 'en_US', '1234.56'];
        yield 'en_IN' => ['12,34,567.50', 'INR', 'en_IN', '1234567.50'];
        yield 'en_IN with groups of three digits' => ['1,234,567.50', 'INR', 'en_IN', '1234567.50'];
        yield 'sv_SE with a minus sign' => ["\u{2212}1 234,50", 'SEK', 'sv_SE', '-1234.50'];
        yield 'zero precision' => ['1 234', 'JPY', 'cs_CZ', '1234'];
        yield 'beyond the int and float range' => ['12 345 678 901 234 567 890,99', 'CZK', 'cs_CZ', '12345678901234567890.99'];
        yield 'negative zero' => ['-0,00', 'CZK', 'cs_CZ', '0.00'];
        yield 'zeros beyond the precision' => ['1 234,5600', 'CZK', 'cs_CZ', '1234.56'];
        yield 'decimal zeros with zero precision' => ['1 234,00', 'JPY', 'cs_CZ', '1234'];
    }

    /**
     * @param non-empty-string $currency
     */
    #[DataProvider('dataParsesLocalizedAmountsProvider')]
    public function testParsesLocalizedAmounts(string $amount, string $currency, string $locale, string $expected): void
    {
        $money = Money::fromHumanReadable($amount, $currency, $locale);

        $this->assertSame($expected, $money->getDecimal());
        $this->assertSame(Currency::of($currency), $money->getCurrency());
    }

    /**
     * @return iterable<string, array{string, non-empty-string, string, numeric-string}>
     */
    public static function dataParsesAmountsWithTheCurrencyProvider(): iterable
    {
        yield 'symbol after the amount' => ['1 234,56 Kč', 'CZK', 'cs_CZ', '1234.56'];
        yield 'negative with a symbol after the amount' => ['-1 234,56 Kč', 'CZK', 'cs_CZ', '-1234.56'];
        yield 'symbol with surrounding whitespace' => ['  1 234,56 Kč ', 'CZK', 'cs_CZ', '1234.56'];
        yield 'code before the amount' => ['CZK 10', 'CZK', 'cs_CZ', '10.00'];
        yield 'code after the amount' => ['10 CZK', 'CZK', 'cs_CZ', '10.00'];
        yield 'symbol before the amount' => ['$1,234.56', 'USD', 'en_US', '1234.56'];
        yield 'minus before the symbol' => ['-€1,234.56', 'EUR', 'en_US', '-1234.56'];
        yield 'minus after the code' => ['CHF-1’234.50', 'CHF', 'de_CH', '-1234.50'];
    }

    /**
     * @param non-empty-string $currency
     */
    #[DataProvider('dataParsesAmountsWithTheCurrencyProvider')]
    public function testParsesAmountsWithTheCurrency(string $amount, string $currency, string $locale, string $expected): void
    {
        $this->assertSame($expected, Money::fromHumanReadable($amount, $currency, $locale)->getDecimal());
    }

    /**
     * @return iterable<string, array{string, non-empty-string, string, numeric-string}>
     */
    public static function dataAcceptsADotOrACommaAsTheDecimalSeparatorWhenItIsNotAGroupingSeparatorProvider(): iterable
    {
        yield 'dot in cs_CZ' => ['12.50', 'CZK', 'cs_CZ', '12.50'];
        yield 'dot with grouping in cs_CZ' => ['1 234.50', 'CZK', 'cs_CZ', '1234.50'];
        yield 'dot in fr_FR' => ['12.5', 'EUR', 'fr_FR', '12.50'];
        yield 'dot with more digits than a group' => ['1.0000', 'CZK', 'cs_CZ', '1.00'];
        yield 'dot after more digits than a group' => ['1234.560', 'CZK', 'cs_CZ', '1234.56'];
        yield 'dot after a grouped integer part' => ['1 234.500', 'CZK', 'cs_CZ', '1234.50'];
        yield 'comma after more digits than a group in de_CH' => ['1234,500', 'CHF', 'de_CH', '1234.50'];
        yield 'comma in de_CH' => ['1’234,50', 'CHF', 'de_CH', '1234.50'];
    }

    /**
     * @param non-empty-string $currency
     */
    #[DataProvider('dataAcceptsADotOrACommaAsTheDecimalSeparatorWhenItIsNotAGroupingSeparatorProvider')]
    public function testAcceptsADotOrACommaAsTheDecimalSeparatorWhenItIsNotAGroupingSeparator(string $amount, string $currency, string $locale, string $expected): void
    {
        $this->assertSame($expected, Money::fromHumanReadable($amount, $currency, $locale)->getDecimal());
    }

    #[TestWith(['1.234', 'EUR', 'de_DE', '1234.00'])]
    #[TestWith(['1,234', 'USD', 'en_US', '1234.00'])]
    public function testTreatsTheGroupingSeparatorOfTheLocaleAsGrouping(string $amount, string $currency, string $locale, string $expected): void
    {
        $this->assertSame($expected, Money::fromHumanReadable($amount, $currency, $locale)->getDecimal());
    }

    #[TestWith(['cs_CZ'])]
    #[TestWith(['de_DE'])]
    #[TestWith(['de_CH'])]
    #[TestWith(['en_US'])]
    #[TestWith(['sv_SE'])]
    #[TestWith(['ar_EG'], 'Arabic-Indic digits and directional marks')]
    #[TestWith(['fa_IR'], 'Persian digits and directional marks')]
    #[TestWith(['ar_EG', 'EGP'], 'directional mark in the currency symbol')]
    #[TestWith(['ar_SA', 'SAR'], 'directional mark in another currency symbol')]
    #[TestWith(['he_IL', 'ILS'], 'directional mark before the currency symbol')]
    public function testParsesTheFormattedAmount(string $locale, string $currency = 'EUR'): void
    {
        foreach (['-1234567.89', '0.05', '1000000', '-12345678901234567.89'] as $decimal) {
            $money = Money::fromDecimal($decimal, $currency);

            $this->assertSame($money->getDecimal(), Money::fromHumanReadable($money->toHumanReadable($locale), $currency, $locale)->getDecimal());
            $this->assertSame($money->getDecimal(), Money::fromHumanReadable($money->toHumanReadableAmount($locale), $currency, $locale)->getDecimal());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dataParsesTheFormattedAmountInEveryLocaleProvider(): iterable
    {
        foreach (\ResourceBundle::getLocales('') as $locale) {
            yield $locale => [$locale];
        }
    }

    #[DataProvider('dataParsesTheFormattedAmountInEveryLocaleProvider')]
    public function testParsesTheFormattedAmountInEveryLocale(string $locale): void
    {
        foreach (['EUR', 'BHD', 'JPY', 'INR'] as $currency) {
            // in cents, e.g. -123.456 BHD and -1,234.56 EUR for -123456
            foreach (['0', '5', '-5', '123456', '-123456', '1234567890', '-1234567890'] as $cents) {
                $money = Money::fromCents($cents, $currency);

                foreach ([$money->toHumanReadable($locale), $money->toHumanReadableAmount($locale)] as $formatted) {
                    $this->assertSame(
                        $money->getDecimal(),
                        Money::fromHumanReadable($formatted, $currency, $locale)->getDecimal(),
                        "\"{$formatted}\" in {$locale}",
                    );
                }
            }
        }
    }

    /**
     * @return iterable<string, array{string, non-empty-string, string, numeric-string}>
     */
    public static function dataParsesTheCurrencyFormatAndTheNumberFormatOfTheLocaleProvider(): iterable
    {
        // en_DE writes amounts with a currency as in en_US, but numbers with a decimal comma as in de_DE
        yield 'number format without a currency' => ['1.234,50', 'EUR', 'en_DE', '1234.50'];
        yield 'currency format with a currency' => ['€1,234.50', 'EUR', 'en_DE', '1234.50'];
        yield 'decimal comma of the number format' => ['12,50', 'EUR', 'en_DE', '12.50'];
        yield 'decimal dot of the currency format' => ['12.50', 'EUR', 'en_DE', '12.50'];
        yield 'three decimal places with a currency' => ['BHD 1.000', 'BHD', 'en_DE', '1.000'];
        yield 'three decimal places without a currency' => ['1,000', 'BHD', 'en_DE', '1.000'];
        yield 'zeros beyond the precision in the number format' => ['1.234,500', 'EUR', 'en_DE', '1234.50'];
        yield 'grouping dot of the number format' => ['1.234', 'EUR', 'en_DE', '1234.00'];
        yield 'grouping comma of the currency format' => ['€1,234', 'EUR', 'en_DE', '1234.00'];
        yield 'number format with a currency' => ['1.234,50 €', 'EUR', 'en_DE', '1234.50'];
        yield 'separators of the currency' => ['1,234.50 €', 'EUR', 'en_DK', '1234.50'];
        yield 'separators of another currency' => ['1.234,50 kr.', 'DKK', 'en_DK', '1234.50'];
        yield 'number format with Indian grouping' => ['-१२,३४,५६७.८९', 'INR', 'mr', '-1234567.89'];
        yield 'currency format without Indian grouping' => ['-₹१,२३४,५६७.८९', 'INR', 'mr', '-1234567.89'];
        yield 'minus after the amount' => ['€ 1.234,50-', 'EUR', 'fy', '-1234.50'];
        yield 'minus between the currency and the amount' => ['€- 1,234.50', 'EUR', 'luy', '-1234.50'];
    }

    /**
     * @param non-empty-string $currency
     */
    #[DataProvider('dataParsesTheCurrencyFormatAndTheNumberFormatOfTheLocaleProvider')]
    public function testParsesTheCurrencyFormatAndTheNumberFormatOfTheLocale(string $amount, string $currency, string $locale, string $expected): void
    {
        $this->assertSame($expected, Money::fromHumanReadable($amount, $currency, $locale)->getDecimal());
    }

    public function testParsesInTheApplicationLocaleByDefault(): void
    {
        $this->assertSame('1234.56', Money::fromHumanReadable('1,234.56', 'EUR')->getDecimal());

        $this->app->setLocale('cs_CZ');

        $this->assertSame('1234.56', Money::fromHumanReadable('1 234,56', 'EUR')->getDecimal());
    }

    /**
     * @return iterable<string, array{string, non-empty-string, string}>
     */
    public static function dataThrowsExceptionForAnAmountNotInTheFormatOfTheLocaleProvider(): iterable
    {
        yield 'empty string' => ['', 'EUR', 'en_US'];
        yield 'text' => ['abc', 'EUR', 'en_US'];
        yield 'separators of another locale' => ['1,234.56', 'EUR', 'de_DE'];
        yield 'exponent' => ['1e2', 'EUR', 'en_US'];
        yield 'two signs' => ['--1', 'EUR', 'en_US'];
        yield 'signs before and after the currency' => ['-€-1', 'EUR', 'en_US'];
        yield 'trailing sign' => ['5-', 'EUR', 'en_US'];
        yield 'consecutive grouping separators' => ['1,,234', 'EUR', 'en_US'];
        yield 'grouping separator in the fraction' => ['1.234,5', 'EUR', 'en_US'];
        yield 'dot in cs_CZ with a comma' => ['1.234,5', 'CZK', 'cs_CZ'];
        yield 'grouping separator typed as the decimal one' => ['12.50', 'EUR', 'de_DE'];
        yield 'comma as the decimal separator in en_US' => ['12,50', 'USD', 'en_US'];
        yield 'short last group' => ['1 23', 'CZK', 'cs_CZ'];
        yield 'long last group' => ['1,2345', 'USD', 'en_US'];
        yield 'long first group' => ['1234,567', 'USD', 'en_US'];
        yield 'short middle group' => ['1.23.456', 'EUR', 'de_DE'];
        yield 'long first group in en_IN' => ['123,45,678', 'INR', 'en_IN'];
        yield 'mixed group sizes in en_IN' => ['1,23,456,789', 'INR', 'en_IN'];
        yield 'dot that may group thousands in cs_CZ' => ['1.000', 'CZK', 'cs_CZ'];
        yield 'dot that may group thousands with the currency in cs_CZ' => ['1.000 Kč', 'CZK', 'cs_CZ'];
        yield 'dot that may group thousands in fr_FR' => ['1.500 €', 'EUR', 'fr_FR'];
        yield 'dot that may group thousands with zero precision' => ['1.000', 'JPY', 'cs_CZ'];
        yield 'dot that may group thousands after two digits' => ['12.500', 'CZK', 'cs_CZ'];
        yield 'comma that may group thousands in de_CH' => ['1,000 CHF', 'CHF', 'de_CH'];
        // the decimal separator of one format of en_DE groups thousands in the other one
        yield 'dot of the currency format that groups thousands in the number format' => ['1.000 €', 'EUR', 'en_DE'];
        yield 'dot of the currency format before the amount' => ['€1.500', 'EUR', 'en_DE'];
        yield 'dot of the currency format with non-zero digits' => ['€1.234', 'EUR', 'en_DE'];
        yield 'comma of the number format that groups thousands in the currency format' => ['1,000', 'EUR', 'en_DE'];
        yield 'comma of the number format with non-zero digits' => ['1,234', 'EUR', 'en_DE'];
        yield 'dot of the currency format with zero precision' => ['JPY 1.000', 'JPY', 'en_DE'];
        yield 'dot of the currency format of the currency' => ['1.000 €', 'EUR', 'en_DK'];
        // fr_CH separates decimals with a dot in the currency format and with a comma in the number format,
        // either of them may be typed to group thousands as in cs_CZ
        yield 'dot that may group thousands in the number format' => ['1.000', 'EUR', 'fr_CH'];
        yield 'comma that may group thousands in the currency format' => ['€1,000', 'EUR', 'fr_CH'];
        yield 'missing integer part' => ['.5', 'EUR', 'en_US'];
        yield 'missing fraction' => ['1.', 'EUR', 'en_US'];
        yield 'another currency' => ['1 234,56 €', 'CZK', 'cs_CZ'];
        yield 'currency before and after the amount' => ['€1€', 'EUR', 'en_US'];
        yield 'currency inside the amount' => ['1€234', 'EUR', 'en_US'];
    }

    /**
     * @param non-empty-string $currency
     */
    #[DataProvider('dataThrowsExceptionForAnAmountNotInTheFormatOfTheLocaleProvider')]
    public function testThrowsExceptionForAnAmountNotInTheFormatOfTheLocale(string $amount, string $currency, string $locale): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage("Amount must be a number in the format of the locale \"{$locale}\", \"{$amount}\" given.");

        Money::fromHumanReadable($amount, $currency, $locale);
    }

    #[TestWith(['1,234', 'CZK', 2], 'more decimal places')]
    #[TestWith(['1,2301', 'CZK', 2], 'non-zero digit after zeros')]
    #[TestWith(['10,5', 'JPY', 0], 'zero precision')]
    public function testThrowsExceptionForNonZeroDigitsBeyondTheCurrencyPrecision(string $amount, string $currency, int $precision): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage("Amount must not have non-zero digits beyond the currency precision of {$precision} decimal places, \"{$amount}\" given.");

        Money::fromHumanReadable($amount, $currency, 'cs_CZ');
    }

    public function testThrowsExceptionCatchableAsMoneyExceptionAndInvalidArgument(): void
    {
        try {
            Money::fromHumanReadable('abc', 'EUR', 'en_US');
            $this->fail('No exception was thrown.');
        } catch (\Throwable $exception) {
            $this->assertInstanceOf(MoneyException::class, $exception);
            $this->assertInstanceOf(\InvalidArgumentException::class, $exception);
        }
    }

    public function testCreatesMoneyOfTheClassItIsCalledOn(): void
    {
        $this->assertInstanceOf(TestExampleMoney::class, TestExampleMoney::fromHumanReadable('1', 'EUR', 'en_US'));
    }

    public function testUsesTheDefaultParserByDefault(): void
    {
        $this->assertInstanceOf(AmountParser::class, $this->parser);
    }

    public function testParsesByTheParserBoundByTheApplication(): void
    {
        $parser = new FakeAmountParser('12.30');
        $this->bindParser($parser);
        $this->app->setLocale('cs_CZ');

        $money = Money::fromHumanReadable('twelve euros thirty', 'EUR');

        $this->assertSame('12.30', $money->getDecimal());
        $this->assertSame([['twelve euros thirty', Currency::of('EUR'), 'cs_CZ']], $parser->calls);
    }

    public function testParsesByASubclassOfTheDefaultParserBoundByTheApplication(): void
    {
        $this->bindParser(new class () extends AmountParser {
            // "~" for an approximate amount
            public function parse(string $amount, Contracts\Currency $currency, string $locale): string
            {
                return parent::parse(ltrim($amount, '~'), $currency, $locale);
            }

            protected function currencies(string $locale, Contracts\Currency $currency): array
            {
                return [...parent::currencies($locale, $currency), 'euros'];
            }

            protected function decimalFormatter(string $locale, Contracts\Currency $currency): \NumberFormatter
            {
                $formatter = parent::decimalFormatter($locale, $currency);
                $formatter->setSymbol(\NumberFormatter::GROUPING_SEPARATOR_SYMBOL, '_');
                return $formatter;
            }
        });

        $this->assertSame('1234.56', Money::fromHumanReadable('~1,234.56 euros', 'EUR', 'en_US')->getDecimal());
        $this->assertSame('1234.56', Money::fromHumanReadable('€1,234.56', 'EUR', 'en_US')->getDecimal());
        $this->assertSame('1234.56', Money::fromHumanReadable('1_234.56', 'EUR', 'en_US')->getDecimal());
    }

    public function testReadsTheMinusSignOfTheFormatsOfASubclassAsNegative(): void
    {
        $this->bindParser(new class () extends AmountParser {
            protected function currencyFormatter(string $locale, Contracts\Currency $currency): \NumberFormatter
            {
                $formatter = parent::currencyFormatter($locale, $currency);
                $formatter->setSymbol(\NumberFormatter::MINUS_SIGN_SYMBOL, "\u{2013}");
                return $formatter;
            }

            protected function decimalFormatter(string $locale, Contracts\Currency $currency): \NumberFormatter
            {
                $formatter = parent::decimalFormatter($locale, $currency);
                $formatter->setSymbol(\NumberFormatter::MINUS_SIGN_SYMBOL, "\u{2013}");
                return $formatter;
            }
        });

        $this->assertSame('-1234.56', Money::fromHumanReadable("\u{2013}1 234,56", 'CZK', 'cs_CZ')->getDecimal());
        $this->assertSame('-1234.56', Money::fromHumanReadable("\u{2013}1 234,56 Kč", 'CZK', 'cs_CZ')->getDecimal());
        $this->assertSame('-1234.56', Money::fromHumanReadable('-1 234,56', 'CZK', 'cs_CZ')->getDecimal());
    }

    #[TestWith(['12.3000', 'EUR', '12.30'], 'zeros beyond the precision')]
    #[TestWith(['-12', 'JPY', '-12'], 'integer')]
    public function testNormalizesTheDecimalOfTheBoundParser(string $decimal, string $currency, string $expected): void
    {
        $this->bindParser(new FakeAmountParser($decimal));

        $this->assertSame($expected, Money::fromHumanReadable('twelve', $currency, 'en_US')->getDecimal());
    }

    #[TestWith(['12,345 €', '12.345', 'EUR', 2], 'more decimal places')]
    #[TestWith(['12,5 ¥', '12.5', 'JPY', 0], 'zero precision')]
    public function testThrowsExceptionWithTheGivenAmountForADecimalOfTheBoundParserWithNonZeroDigitsBeyondTheCurrencyPrecision(string $amount, string $decimal, string $currency, int $precision): void
    {
        $this->bindParser(new FakeAmountParser($decimal));

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage("Amount must not have non-zero digits beyond the currency precision of {$precision} decimal places, \"{$decimal}\" parsed from \"{$amount}\" given.");

        Money::fromHumanReadable($amount, $currency, 'en_US');
    }

    #[TestWith(['1,234.56 €', '1,234.56'], 'localized number')]
    #[TestWith(['1 000 €', '1e3'], 'exponent')]
    #[TestWith(['abc', ''], 'empty string')]
    public function testThrowsExceptionWithTheGivenAmountForADecimalOfTheBoundParserNotInDecimalNotation(string $amount, string $decimal): void
    {
        $this->bindParser(new FakeAmountParser($decimal));

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage("Amount must be an integer or a number in decimal notation, \"{$decimal}\" parsed from \"{$amount}\" given.");

        Money::fromHumanReadable($amount, 'EUR', 'en_US');
    }

    public function testParsesTheCurrencySymbolOfTheBoundFormatter(): void
    {
        MoneyFormatterFacade::swap(new class () extends MoneyFormatter {
            public function humanReadableCurrency(Contracts\Currencyable|Contracts\Money $currencyOrMoney, ?string $locale = null): string
            {
                return 'Euro';
            }
        });

        $this->assertSame('1234.56', Money::fromHumanReadable('1,234.56 Euro', 'EUR', 'en_US')->getDecimal());
        $this->assertSame('1234.56', Money::fromHumanReadable('EUR 1,234.56', 'EUR', 'en_US')->getDecimal());

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Amount must be a number in the format of the locale "en_US", "€1,234.56" given.');

        Money::fromHumanReadable('€1,234.56', 'EUR', 'en_US');
    }

    public function testDoesNotReadTheGroupingDotOfTheCurrencyFormatOfASubclassAsTheDecimalSeparator(): void
    {
        $this->bindParser(new class () extends AmountParser {
            protected function currencyFormatter(string $locale, Contracts\Currency $currency): \NumberFormatter
            {
                $formatter = parent::currencyFormatter($locale, $currency);
                $formatter->setSymbol(\NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL, '.');
                return $formatter;
            }
        });

        $this->assertSame('1234.00', Money::fromHumanReadable('1.234', 'CZK', 'cs_CZ')->getDecimal());
    }

    public function testDoesNotReadTheGroupingDotOfTheNumberFormatOfASubclassAsTheDecimalSeparator(): void
    {
        $this->bindParser(new class () extends AmountParser {
            protected function decimalFormatter(string $locale, Contracts\Currency $currency): \NumberFormatter
            {
                $formatter = parent::decimalFormatter($locale, $currency);
                $formatter->setSymbol(\NumberFormatter::GROUPING_SEPARATOR_SYMBOL, '.');
                return $formatter;
            }
        });

        $this->assertSame('1234.00', Money::fromHumanReadable('1.234 Kč', 'CZK', 'cs_CZ')->getDecimal());
    }

    public function testParsesTheTrailingMinusSignOfTheNumberFormatOfASubclass(): void
    {
        $this->bindParser(new class () extends AmountParser {
            protected function decimalFormatter(string $locale, Contracts\Currency $currency): \NumberFormatter
            {
                $formatter = parent::decimalFormatter($locale, $currency);
                $formatter->setPattern('#,##0.00;#,##0.00-');
                return $formatter;
            }
        });

        $this->assertSame('-1234.56', Money::fromHumanReadable('1,234.56-', 'EUR', 'en_US')->getDecimal());
    }

    public function testReadsTheFormatsOfANewParserWithoutATrailingSign(): void
    {
        // a new parser reads the formats of the locale again, which the bound one has cached
        $this->bindParser(new AmountParser());

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Amount must be a number in the format of the locale "en_US", "5-" given.');

        Money::fromHumanReadable('5-', 'EUR', 'en_US');
    }

    public function testAcceptsAStraightApostropheForTheTypographicOneOfASubclass(): void
    {
        $this->bindParser(new class () extends AmountParser {
            protected function decimalFormatter(string $locale, Contracts\Currency $currency): \NumberFormatter
            {
                $formatter = parent::decimalFormatter($locale, $currency);
                $formatter->setSymbol(\NumberFormatter::GROUPING_SEPARATOR_SYMBOL, "\u{2019}");
                return $formatter;
            }
        });

        $this->assertSame('1234.50', Money::fromHumanReadable("1'234.50", 'EUR', 'en_US')->getDecimal());
    }

    public function testIgnoresAnEmptyCurrencyOfASubclass(): void
    {
        $this->bindParser(new class () extends AmountParser {
            protected function currencies(string $locale, Contracts\Currency $currency): array
            {
                return [...parent::currencies($locale, $currency), ''];
            }
        });

        $this->assertSame('1234.00', Money::fromHumanReadable('1.234', 'EUR', 'en_DE')->getDecimal());
    }

    /**
     * Binds the parser in the container as an application does before the first use of the facade.
     */
    private function bindParser(Contracts\AmountParser $parser): void
    {
        $this->app->instance(Contracts\AmountParser::class, $parser);
        AmountParserFacade::clearResolvedInstance(Contracts\AmountParser::class);
    }
}
