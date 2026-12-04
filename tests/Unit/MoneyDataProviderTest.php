<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;
use JosefTraxler\LaravelMoney\Providers\MoneyDataProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Stubs\FakeConfig;
use Tests\TestCase;

final class MoneyDataProviderTest extends TestCase
{
    private FakeConfig $config;
    private MoneyDataProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->config = new FakeConfig();
        $this->provider = new MoneyDataProvider($this->config);
    }

    #[TestWith([null])]
    #[TestWith([''])]
    public function testHasNoDefaultCurrencyWhenItIsNotConfigured(?string $currency): void
    {
        $this->config->set('money.default_currency', $currency);

        $this->assertNull($this->provider->defaultCurrency());
    }

    public function testReturnsTheConfiguredDefaultCurrency(): void
    {
        $this->config->set('money.default_currency', 'eur');

        $this->assertSame(Currency::of('EUR'), $this->provider->defaultCurrency());
    }

    public function testThrowsExceptionWhenTheDefaultCurrencyIsNotAString(): void
    {
        $this->config->set('money.default_currency', 978);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid default currency, value must be a string.');

        $this->provider->defaultCurrency();
    }

    public function testCachesThePrecisionUntilTheCacheIsFlushed(): void
    {
        $this->config->set('money.currencies.EUR.precision', 3);
        $this->assertSame(3, $this->provider->precision(Currency::of('EUR')));

        $this->config->set('money.currencies.EUR.precision', 4);
        $this->assertSame(3, $this->provider->precision(Currency::of('EUR')));

        $this->provider->flushCache();
        $this->assertSame(4, $this->provider->precision(Currency::of('EUR')));
    }

    /**
     * @return iterable<string, array{non-empty-string, int}>
     */
    public static function dataDetectsTheDefaultPrecisionByTheCurrencyProvider(): iterable
    {
        $zeroDecimal = [
            'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA',
            'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
        ];
        foreach ($zeroDecimal as $code) {
            yield $code => [$code, 0];
        }
        foreach (['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'] as $code) {
            yield $code => [$code, 3];
        }
        yield 'EUR' => ['EUR', 2];
        yield 'CZK' => ['CZK', 2];
    }

    /**
     * @param non-empty-string $code
     */
    #[DataProvider('dataDetectsTheDefaultPrecisionByTheCurrencyProvider')]
    public function testDetectsTheDefaultPrecisionByTheCurrency(string $code, int $expected): void
    {
        $this->assertSame($expected, $this->provider->getDefaultPrecision(Currency::of($code)));
    }

    public function testUsesTheConfiguredDefaultPrecisionInsteadOfTheDetectedOne(): void
    {
        $this->config->set('money.default_precision', 4);

        $this->assertSame(4, $this->provider->precision(Currency::of('JPY')));
        $this->assertSame(4, $this->provider->getDefaultPrecision(Currency::of('EUR')));
    }

    public function testThrowsExceptionWhenTheDefaultPrecisionIsNotAnInteger(): void
    {
        $this->config->set('money.default_precision', 'invalid');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid default precision, value must be an integer.');

        $this->provider->getDefaultPrecision(Currency::of('EUR'));
    }

    public function testThrowsExceptionWhenTheDefaultPrecisionIsNegative(): void
    {
        $this->config->set('money.default_precision', -1);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid default precision, value must be greater than or equal to 0.');

        $this->provider->getDefaultPrecision(Currency::of('EUR'));
    }
}
