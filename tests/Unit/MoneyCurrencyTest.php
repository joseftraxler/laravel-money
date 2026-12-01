<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleCurrencyEnum;
use Tests\Examples\TestExampleCurrencyModel;
use Tests\TestCase;

final class MoneyCurrencyTest extends TestCase
{
    public function testCreatesACurrencyInstanceFromCurrencyString(): void
    {
        $this->assertInstanceOf(Currency::class, Currency::of('CZK'));
    }

    public function testCreatesACurrencyInstanceOnce(): void
    {
        $this->assertSame(Currency::of('CZK'), Currency::of('CZK'));
    }

    public function testCreatesACurrencyInstanceFromCurrencyableObject(): void
    {
        $this->assertSame(TestExampleCurrencyEnum::CZK->value, Currency::of(TestExampleCurrencyEnum::CZK)->getCode());
    }

    public function testCreatesACurrencyInstanceFromCurrencyableModel(): void
    {
        $this->assertSame('CZK', Currency::of(new TestExampleCurrencyModel(['code' => 'CZK']))->getCode());
    }

    public function testCreatesCaseInsensitiveCurrencyInstance(): void
    {
        $this->assertSame(Currency::of('CZK'), Currency::of('Czk'));
        $this->assertSame('CZK', Currency::of('Czk')->getCode());
    }

    public function testComparesCurrenciesWithDifferentCases(): void
    {
        $this->assertTrue(Currency::of('CZK')->equals('czk'));
    }

    public function testReadsPrecisionFromConfiguredCurrencies(): void
    {
        $this->app->make('config')->set('money.currencies.XAA.precision', 4);

        $this->assertSame(4, Currency::of('XAA')->getPrecision());
    }

    public function testThrowsExceptionWhenConfiguredCurrencyPrecisionIsNotAnInteger(): void
    {
        $this->app->make('config')->set('money.currencies.XAB.precision', 'invalid');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid precision for currency XAB, value must be an integer.');

        Currency::of('XAB')->getPrecision();
    }

    public function testThrowsExceptionWhenConfiguredCurrencyPrecisionIsNegative(): void
    {
        $this->app->make('config')->set('money.currencies.XAC.precision', -1);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Invalid precision for currency XAC, value must be greater than or equal to 0.');

        Currency::of('XAC')->getPrecision();
    }

    public function testUsesDefaultPrecisionDetection(): void
    {
        $this->assertSame(0, Currency::of('JPY')->getPrecision());
        $this->assertSame(3, Currency::of('BHD')->getPrecision());
        $this->assertSame(2, Currency::of('EUR')->getPrecision());
    }

    public function testConvertsToTheCurrencyCode(): void
    {
        $this->assertSame('CZK', (string) Currency::of('czk'));
    }

    #[TestWith(['CZ', 'CZ'], 'shorter code')]
    #[TestWith(['CZKK', 'CZKK'], 'longer code')]
    #[TestWith(["CZK\n", "CZK\n"], 'code with trailing newline')]
    #[TestWith(['czkk', 'CZKK'], 'lowercase code')]
    public function testThrowsExceptionForAnInvalidCurrencyCode(string $code, string $given): void
    {
        $this->expectException(InvalidCurrencyException::class);
        $this->expectExceptionMessage("Currency code must be a valid ISO 4217 code, \"{$given}\" given.");

        Currency::of($code);
    }
}
