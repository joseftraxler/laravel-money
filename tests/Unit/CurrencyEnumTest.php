<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleInvalidCurrencyEnum;
use Tests\Examples\TestExampleTraitCurrencyEnum;
use Tests\TestCase;

final class CurrencyEnumTest extends TestCase
{
    public function testReturnsTheValueOfTheCaseAsTheCode(): void
    {
        $this->assertSame('CZK', TestExampleTraitCurrencyEnum::CZK->getCode());
        $this->assertSame(Currency::of('CZK'), Currency::of(TestExampleTraitCurrencyEnum::CZK));
        $this->assertSame('EUR', Money::fromDecimal('12.50', TestExampleTraitCurrencyEnum::EUR)->getCurrency()->getCode());
    }

    #[DataProvider('dataThrowsExceptionWhenTheValueIsNotAnIso4217CodeProvider')]
    public function testThrowsExceptionWhenTheValueIsNotAnIso4217Code(TestExampleInvalidCurrencyEnum $currency, string $given): void
    {
        $this->expectException(InvalidCurrencyException::class);
        $this->expectExceptionMessage("Currency code must be a valid ISO 4217 code, \"{$given}\" given.");

        $currency->getCode();
    }

    /**
     * @return iterable<string, array{TestExampleInvalidCurrencyEnum, string}>
     */
    public static function dataThrowsExceptionWhenTheValueIsNotAnIso4217CodeProvider(): iterable
    {
        yield 'longer code' => [TestExampleInvalidCurrencyEnum::Euro, 'EURO'];
        yield 'lowercase code' => [TestExampleInvalidCurrencyEnum::Eur, 'eur'];
    }

    public function testThrowsExceptionWhenTheEnumIsGivenAsTheCurrency(): void
    {
        $this->expectException(InvalidCurrencyException::class);

        Money::fromDecimal('12.50', TestExampleInvalidCurrencyEnum::Euro);
    }

    #[TestWith([TestExampleTraitCurrencyEnum::EUR, 'en', '€'])]
    #[TestWith([TestExampleTraitCurrencyEnum::CZK, 'cs', 'Kč'])]
    #[TestWith([TestExampleTraitCurrencyEnum::CZK, 'en', 'CZK'])]
    public function testReturnsTheSymbolForTheLocale(TestExampleTraitCurrencyEnum $currency, string $locale, string $symbol): void
    {
        $this->assertSame($symbol, $currency->getSymbol($locale));
    }

    public function testReturnsTheSymbolForTheLocaleOfTheApplication(): void
    {
        $this->assertSame('€', TestExampleTraitCurrencyEnum::EUR->getSymbol());
    }

    #[DataProvider('dataReturnsTheNameForTheLocaleProvider')]
    public function testReturnsTheNameForTheLocale(TestExampleTraitCurrencyEnum $currency, string $locale, string $name): void
    {
        $this->assertSame($name, $currency->getName($locale));
    }

    /**
     * @return iterable<string, array{TestExampleTraitCurrencyEnum, string, string}>
     */
    public static function dataReturnsTheNameForTheLocaleProvider(): iterable
    {
        yield 'cs' => [TestExampleTraitCurrencyEnum::CZK, 'cs', 'česká koruna'];
        yield 'locale falling back to its language' => [TestExampleTraitCurrencyEnum::CZK, 'cs_CZ', 'česká koruna'];
        yield 'de' => [TestExampleTraitCurrencyEnum::EUR, 'de', 'Euro'];
        yield 'currency without a name' => [TestExampleTraitCurrencyEnum::XAA, 'en', 'XAA'];
        // a regional locale with its own table of the currencies without the currency falls back to its parents
        yield 'en_GB with its parent en_001' => [TestExampleTraitCurrencyEnum::CZK, 'en_GB', 'Czech Koruna'];
        yield 'en_GB with its own name' => [TestExampleTraitCurrencyEnum::GBP, 'en_GB', 'British Pound'];
        yield 'fr_CA' => [TestExampleTraitCurrencyEnum::CZK, 'fr_CA', 'couronne tchèque'];
        yield 'de_CH' => [TestExampleTraitCurrencyEnum::CHF, 'de_CH', 'Schweizer Franken'];
        yield 'locale with a hyphen' => [TestExampleTraitCurrencyEnum::CZK, 'es-MX', 'corona checa'];
        yield 'locale with keywords' => [TestExampleTraitCurrencyEnum::EUR, 'de_AT@currency=EUR', 'Euro'];
        yield 'unknown locale' => [TestExampleTraitCurrencyEnum::EUR, 'xx', 'EUR'];
        yield 'root locale' => [TestExampleTraitCurrencyEnum::EUR, '', 'EUR'];
    }

    public function testReturnsTheNameForTheLocaleOfTheApplication(): void
    {
        $this->assertSame('Japanese Yen', TestExampleTraitCurrencyEnum::JPY->getName());
    }

    public function testReturnsTheCodeAsTheNameWhenIntlThrowsExceptions(): void
    {
        $useExceptions = ini_set('intl.use_exceptions', '1');

        try {
            // fr_FR has no bundle, fr has no name for XAA
            $this->assertSame('XAA', TestExampleTraitCurrencyEnum::XAA->getName('fr_FR'));
            $this->assertSame('dinar bahreïni', TestExampleTraitCurrencyEnum::BHD->getName('fr_FR'));
        } finally {
            ini_set('intl.use_exceptions', (string) $useExceptions);
        }
    }

    public function testReturnsThePrecisionOfTheCurrency(): void
    {
        $this->assertSame(0, TestExampleTraitCurrencyEnum::JPY->getPrecision());
        $this->assertSame(3, TestExampleTraitCurrencyEnum::BHD->getPrecision());
        $this->assertSame(2, TestExampleTraitCurrencyEnum::EUR->getPrecision());
    }

    public function testReadsThePrecisionFromTheConfiguration(): void
    {
        $this->app->make('config')->set('money.currencies.XAA.precision', 4);

        $this->assertSame(4, TestExampleTraitCurrencyEnum::XAA->getPrecision());
    }
}
