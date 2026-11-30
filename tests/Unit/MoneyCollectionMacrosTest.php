<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Money;
use Tests\Examples\TestExampleMoney;
use Tests\TestCase;

final class MoneyCollectionMacrosTest extends TestCase
{
    public function testAggregatesAmountsOfACollection(): void
    {
        $prices = collect([Money::EUR('2.00'), Money::EUR('-1.50'), Money::EUR('3.20')]);

        $this->assertSame('3.70', $prices->sumMoney()?->getDecimal());
        $this->assertSame('-1.50', $prices->minMoney()?->getDecimal());
        $this->assertSame('3.20', $prices->maxMoney()?->getDecimal());
        $this->assertSame(Currency::of('EUR'), $prices->sumMoney()?->getCurrency());
    }

    public function testReturnsNullForAnEmptyCollection(): void
    {
        $this->assertNull(collect()->sumMoney());
        $this->assertNull(collect()->minMoney());
        $this->assertNull(collect()->maxMoney());
        $this->assertSame('0.00', (collect()->sumMoney() ?? Money::zero('EUR'))->getDecimal());
    }

    public function testSkipsNullValues(): void
    {
        $prices = collect([null, Money::EUR('2.00'), null, Money::EUR('1.00')]);

        $this->assertSame('3.00', $prices->sumMoney()?->getDecimal());
        $this->assertSame('1.00', $prices->minMoney()?->getDecimal());
        $this->assertSame('2.00', $prices->maxMoney()?->getDecimal());

        $this->assertNull(collect([null, null])->sumMoney());
        $this->assertNull(collect([null])->minMoney());
        $this->assertNull(collect([null])->maxMoney());
    }

    public function testIgnoresKeys(): void
    {
        $prices = collect(['first' => Money::EUR('2.00'), 'money' => Money::EUR('1.00'), 7 => Money::EUR('4.00')]);

        $this->assertSame('7.00', $prices->sumMoney()?->getDecimal());
        $this->assertSame('1.00', $prices->minMoney()?->getDecimal());
        $this->assertSame('4.00', $prices->maxMoney()?->getDecimal());
    }

    public function testAggregatesAnEloquentCollection(): void
    {
        $prices = new EloquentCollection([Money::CZK('10'), Money::CZK('5')]);

        $this->assertSame('15.00', $prices->sumMoney()?->getDecimal());
    }

    public function testAggregatesAmountsOfACustomClass(): void
    {
        $prices = collect([TestExampleMoney::USD('1.00'), TestExampleMoney::USD('2.00')]);

        $this->assertSame('3.00', $prices->sumMoney()?->getDecimal());
        $this->assertSame($prices[1], $prices->maxMoney());
    }

    public function testThrowsForAmountsInDifferentCurrencies(): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "EUR", "USD" given.');

        collect([Money::EUR('1.00'), Money::USD('2.00')])->sumMoney();
    }

    public function testIsRegisteredOnTheCollection(): void
    {
        $this->assertTrue(Collection::hasMacro('sumMoney'));
        $this->assertTrue(Collection::hasMacro('minMoney'));
        $this->assertTrue(Collection::hasMacro('maxMoney'));
    }
}
