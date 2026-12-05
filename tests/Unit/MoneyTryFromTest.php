<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Facades\AmountParser as AmountParserFacade;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleMoney;
use Tests\Stubs\FakeAmountParser;
use Tests\TestCase;

final class MoneyTryFromTest extends TestCase
{
    private Contracts\AmountParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = AmountParserFacade::getFacadeRoot();
    }

    protected function tearDown(): void
    {
        $this->app->setLocale('en_US');
        AmountParserFacade::swap($this->parser);
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{int|float|string, non-empty-string, numeric-string}>
     */
    public static function dataCreatesMoneyFromAValidDecimalProvider(): iterable
    {
        yield 'string' => ['123.45', 'EUR', '123.45'];
        yield 'integer' => [1500, 'JPY', '1500'];
        yield 'float rounded to the precision' => [1.005, 'EUR', '1.01'];
        yield 'zeros beyond the precision' => ['19.9900', 'EUR', '19.99'];
        yield 'negative' => ['-0.5', 'BHD', '-0.500'];
    }

    /**
     * @param non-empty-string $currency
     */
    #[DataProvider('dataCreatesMoneyFromAValidDecimalProvider')]
    public function testCreatesMoneyFromAValidDecimal(int|float|string $decimal, string $currency, string $expected): void
    {
        $money = Money::tryFromDecimal($decimal, $currency);

        $this->assertInstanceOf(Money::class, $money);
        $this->assertSame($expected, $money->getDecimal());
        $this->assertSame(Currency::of($currency), $money->getCurrency());
    }

    /**
     * @return iterable<string, array{int|float|string, non-empty-string}>
     */
    public static function dataReturnsNullForAnInvalidDecimalProvider(): iterable
    {
        yield 'not a number' => ['abc', 'EUR'];
        yield 'empty string' => ['', 'EUR'];
        yield 'exponent' => ['1e2', 'EUR'];
        yield 'surrounding whitespace' => [' 10', 'EUR'];
        yield 'localized number' => ['1 234,56', 'EUR'];
        yield 'non-zero digits beyond the precision' => ['12.345', 'EUR'];
        yield 'fractional part with zero precision' => ['12.5', 'JPY'];
        yield 'NAN' => [NAN, 'EUR'];
        yield 'INF' => [INF, 'EUR'];
    }

    /**
     * @param non-empty-string $currency
     */
    #[DataProvider('dataReturnsNullForAnInvalidDecimalProvider')]
    public function testReturnsNullForAnInvalidDecimal(int|float|string $decimal, string $currency): void
    {
        $this->assertNull(Money::tryFromDecimal($decimal, $currency));
    }

    /**
     * @return iterable<string, array{string, non-empty-string, string, numeric-string}>
     */
    public static function dataCreatesMoneyFromAValidLocalizedAmountProvider(): iterable
    {
        yield 'cs_CZ' => ['1 234,56', 'CZK', 'cs_CZ', '1234.56'];
        yield 'cs_CZ with the currency' => ['1 234,56 Kč', 'CZK', 'cs_CZ', '1234.56'];
        yield 'de_DE' => ['1.234,56 €', 'EUR', 'de_DE', '1234.56'];
        yield 'zeros beyond the precision' => ['1,230', 'CZK', 'cs_CZ', '1.23'];
    }

    /**
     * @param non-empty-string $currency
     */
    #[DataProvider('dataCreatesMoneyFromAValidLocalizedAmountProvider')]
    public function testCreatesMoneyFromAValidLocalizedAmount(string $amount, string $currency, string $locale, string $expected): void
    {
        $money = Money::tryFromHumanReadable($amount, $currency, $locale);

        $this->assertInstanceOf(Money::class, $money);
        $this->assertSame($expected, $money->getDecimal());
        $this->assertSame(Currency::of($currency), $money->getCurrency());
    }

    /**
     * @return iterable<string, array{string, non-empty-string, string}>
     */
    public static function dataReturnsNullForAnInvalidLocalizedAmountProvider(): iterable
    {
        yield 'not a number' => ['abc', 'CZK', 'cs_CZ'];
        yield 'empty string' => ['', 'CZK', 'cs_CZ'];
        yield 'minus sign being typed' => ['-', 'CZK', 'cs_CZ'];
        yield 'non-zero digits beyond the precision' => ['12,345', 'CZK', 'cs_CZ'];
        yield 'ambiguous separator' => ['1.000', 'CZK', 'cs_CZ'];
        yield 'symbol of another currency' => ['12,50 €', 'CZK', 'cs_CZ'];
        yield 'grouping dot read as the decimal one' => ['12.50', 'EUR', 'de_DE'];
    }

    /**
     * @param non-empty-string $currency
     */
    #[DataProvider('dataReturnsNullForAnInvalidLocalizedAmountProvider')]
    public function testReturnsNullForAnInvalidLocalizedAmount(string $amount, string $currency, string $locale): void
    {
        $this->assertNull(Money::tryFromHumanReadable($amount, $currency, $locale));
    }

    public function testParsesInTheApplicationLocaleByDefault(): void
    {
        $this->app->setLocale('cs_CZ');

        $this->assertSame('1234.56', Money::tryFromHumanReadable('1 234,56', 'CZK')?->getDecimal());
        $this->assertNull(Money::tryFromHumanReadable('1,234.56', 'CZK'));
    }

    public function testGivesADefaultByTheNullCoalescingOperator(): void
    {
        $this->assertTrue(Money::zero('CZK')->equals(Money::tryFromHumanReadable('abc', 'CZK', 'cs_CZ') ?? Money::zero('CZK')));
        $this->assertTrue(Money::zero('CZK')->equals(Money::tryFromDecimal('abc', 'CZK') ?? Money::zero('CZK')));
    }

    #[TestWith(['XX'])]
    #[TestWith(['EURO'])]
    public function testThrowsExceptionForAnInvalidCurrency(string $currency): void
    {
        $this->expectException(InvalidCurrencyException::class);

        $money = Money::tryFromDecimal('abc', $currency);
    }

    public function testThrowsExceptionForAnInvalidCurrencyOfALocalizedAmount(): void
    {
        $this->expectException(InvalidCurrencyException::class);

        $money = Money::tryFromHumanReadable('abc', 'XX', 'cs_CZ');
    }

    public function testCreatesMoneyOfTheClassItIsCalledOn(): void
    {
        $this->assertInstanceOf(TestExampleMoney::class, TestExampleMoney::tryFromDecimal('1.00', 'USD'));
        $this->assertInstanceOf(TestExampleMoney::class, TestExampleMoney::tryFromHumanReadable('1.00', 'USD', 'en_US'));
    }

    #[TestWith(['12.345'], 'non-zero digits beyond the precision')]
    #[TestWith(['1e3'], 'not in decimal notation')]
    public function testReturnsNullForAnInvalidDecimalOfTheBoundParser(string $decimal): void
    {
        $this->bindParser(new FakeAmountParser($decimal));

        $this->assertNull(Money::tryFromHumanReadable('twelve', 'EUR', 'en_US'));
    }

    public function testDoesNotCatchOtherExceptionsOfTheBoundParser(): void
    {
        $this->bindParser(new class () implements Contracts\AmountParser {
            public function parse(string $amount, Contracts\Currency $currency, string $locale): string
            {
                throw new \RuntimeException('The parser failed.');
            }
        });

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The parser failed.');

        $money = Money::tryFromHumanReadable('12.50', 'EUR', 'en_US');
    }

    private function bindParser(Contracts\AmountParser $parser): void
    {
        $this->app->instance(Contracts\AmountParser::class, $parser);
        AmountParserFacade::clearResolvedInstance(Contracts\AmountParser::class);
    }
}
