<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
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

        $this->expectException(\UnexpectedValueException::class);

        Currency::of('XAB')->getPrecision();
    }

    public function testThrowsExceptionWhenConfiguredCurrencyPrecisionIsNegative(): void
    {
        $this->app->make('config')->set('money.currencies.XAC.precision', -1);

        $this->expectException(\UnexpectedValueException::class);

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
}
