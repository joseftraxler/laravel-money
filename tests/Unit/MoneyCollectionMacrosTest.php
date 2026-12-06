<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleModel;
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
        $this->assertSame('1.23', $prices->avgMoney()?->getDecimal());
        $this->assertSame(Currency::of('EUR'), $prices->sumMoney()?->getCurrency());
    }

    public function testReturnsNullForAnEmptyCollection(): void
    {
        $this->assertNull(collect()->sumMoney());
        $this->assertNull(collect()->minMoney());
        $this->assertNull(collect()->maxMoney());
        $this->assertNull(collect()->avgMoney());
        $this->assertSame('0.00', (collect()->sumMoney() ?? Money::zero('EUR'))->getDecimal());
    }

    #[TestWith(['sumMoney'])]
    #[TestWith(['minMoney'])]
    #[TestWith(['maxMoney'])]
    #[TestWith(['avgMoney'])]
    public function testReturnsTheDefaultForNoMoney(string $macro): void
    {
        $default = Money::CZK('5.00');

        $this->assertNull(collect()->{$macro}(default: null));
        $this->assertSame('0.00', collect()->{$macro}(default: 'CZK')?->getDecimal());
        $this->assertSame(Currency::of('CZK'), collect()->{$macro}(default: 'CZK')?->getCurrency());
        $this->assertSame(Currency::of('GBP'), collect()->{$macro}(default: Currency::of('GBP'))?->getCurrency());
        $this->assertSame($default, collect()->{$macro}(default: $default));
        $this->assertSame($default, collect([null])->{$macro}(default: $default));
        $this->assertSame($default, collect([['price' => null]])->{$macro}('price', $default));
        $this->assertSame($default, collect([1])->{$macro}(fn (): null => null, default: $default));
    }

    #[TestWith(['sumMoney'])]
    #[TestWith(['minMoney'])]
    #[TestWith(['maxMoney'])]
    #[TestWith(['avgMoney'])]
    public function testReturnsTheAggregateRatherThanTheDefault(string $macro): void
    {
        $money = collect([Money::EUR('0.00')])->{$macro}(default: Money::CZK('5.00'));

        $this->assertSame('0.00', $money?->getDecimal());
        $this->assertSame(Currency::of('EUR'), $money->getCurrency());
    }

    #[TestWith(['CZ'])]
    #[TestWith([''])]
    public function testThrowsForAnInvalidCurrencyOfTheDefault(string $default): void
    {
        $this->expectException(InvalidCurrencyException::class);

        // also when there is money to aggregate, so that a wrong default is found
        collect([Money::EUR('1.00')])->sumMoney(default: $default);
    }

    public function testSkipsNullValues(): void
    {
        $prices = collect([null, Money::EUR('2.00'), null, Money::EUR('1.00')]);

        $this->assertSame('3.00', $prices->sumMoney()?->getDecimal());
        $this->assertSame('1.00', $prices->minMoney()?->getDecimal());
        $this->assertSame('2.00', $prices->maxMoney()?->getDecimal());
        $this->assertSame('1.50', $prices->avgMoney()?->getDecimal());

        $this->assertNull(collect([null, null])->sumMoney());
        $this->assertNull(collect([null])->minMoney());
        $this->assertNull(collect([null])->maxMoney());
        $this->assertNull(collect([null, null])->avgMoney());
    }

    public function testIgnoresKeys(): void
    {
        $prices = collect(['first' => Money::EUR('2.00'), 'money' => Money::EUR('1.00'), 7 => Money::EUR('4.00')]);

        $this->assertSame('7.00', $prices->sumMoney()?->getDecimal());
        $this->assertSame('1.00', $prices->minMoney()?->getDecimal());
        $this->assertSame('4.00', $prices->maxMoney()?->getDecimal());
        $this->assertSame('2.33', $prices->avgMoney()?->getDecimal());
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
        $this->assertSame('1.50', $prices->avgMoney()?->getDecimal());
    }

    public function testThrowsForAmountsInDifferentCurrencies(): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "EUR", "USD" given.');

        collect([Money::EUR('1.00'), Money::USD('2.00')])->sumMoney();
    }

    #[TestWith(['sumMoney', '7.00'])]
    #[TestWith(['minMoney', '1.00'])]
    #[TestWith(['maxMoney', '4.00'])]
    #[TestWith(['avgMoney', '2.33'])]
    public function testAggregatesMoneyOfAKey(string $macro, string $expected): void
    {
        $items = collect([['price' => Money::EUR('2.00')], ['price' => Money::EUR('1.00')], ['price' => Money::EUR('4.00')]]);

        $this->assertSame($expected, $items->{$macro}('price')?->getDecimal());
    }

    #[TestWith(['sumMoney', '7.00'])]
    #[TestWith(['minMoney', '1.00'])]
    #[TestWith(['maxMoney', '4.00'])]
    #[TestWith(['avgMoney', '2.33'])]
    public function testAggregatesMoneyOfAnIntegerKey(string $macro, string $expected): void
    {
        $items = collect([[Money::EUR('2.00'), 1], [Money::EUR('1.00'), 2], [Money::EUR('4.00'), 3]]);

        $this->assertSame($expected, $items->{$macro}(0)?->getDecimal());
    }

    #[TestWith(['sumMoney', '7.00'])]
    #[TestWith(['minMoney', '1.00'])]
    #[TestWith(['maxMoney', '4.00'])]
    #[TestWith(['avgMoney', '2.33'])]
    public function testAggregatesMoneyOfAKeyInDotNotation(string $macro, string $expected): void
    {
        // a nested array, a nested object and a model with a relation
        $items = collect([
            ['product' => ['price_eur' => Money::EUR('2.00')]],
            (object) ['product' => (object) ['price_eur' => Money::EUR('1.00')]],
            (new TestExampleModel())->setRelation('product', new TestExampleModel(['price_eur' => '4.00'])),
        ]);

        $this->assertSame($expected, $items->{$macro}('product.price_eur')?->getDecimal());
    }

    #[TestWith(['sumMoney', '7.00'])]
    #[TestWith(['minMoney', '1.00'])]
    #[TestWith(['maxMoney', '4.00'])]
    #[TestWith(['avgMoney', '2.33'])]
    public function testAggregatesMoneyOfAKeyOfAModel(string $macro, string $expected): void
    {
        $items = new EloquentCollection([
            new TestExampleModel(['price_eur' => '2.00']),
            new TestExampleModel(['price_eur' => null]),
            new TestExampleModel(['price_eur' => '1.00']),
            new TestExampleModel(['price_eur' => '4.00']),
        ]);

        $this->assertSame($expected, $items->{$macro}('price_eur')?->getDecimal());
    }

    #[TestWith(['sumMoney', '8.00'])]
    #[TestWith(['minMoney', '1.00'])]
    #[TestWith(['maxMoney', '5.00'])]
    #[TestWith(['avgMoney', '2.67'])]
    public function testAggregatesMoneyOfACallback(string $macro, string $expected): void
    {
        $items = collect([
            ['price' => Money::EUR('1.00'), 'quantity' => 5],
            ['price' => Money::EUR('1.00'), 'quantity' => 1],
            ['price' => Money::EUR('0.50'), 'quantity' => 4],
        ]);

        $this->assertSame($expected, $items->{$macro}(fn (array $item) => $item['price']->multiply($item['quantity']))?->getDecimal());
    }

    #[TestWith(['sumMoney', '3.00'])]
    #[TestWith(['minMoney', '1.00'])]
    #[TestWith(['maxMoney', '2.00'])]
    #[TestWith(['avgMoney', '1.50'])]
    public function testPassesKeysToTheCallback(string $macro, string $expected): void
    {
        $prices = collect(['first' => Money::EUR('2.00'), 'second' => Money::EUR('1.00'), 'third' => Money::EUR('9.00')]);

        $this->assertSame($expected, $prices->{$macro}(fn (Money $price, string $key) => $key === 'third' ? null : $price)?->getDecimal());
    }

    #[TestWith(['sumMoney', '3.00'])]
    #[TestWith(['minMoney', '1.00'])]
    #[TestWith(['maxMoney', '2.00'])]
    #[TestWith(['avgMoney', '1.50'])]
    public function testSkipsNullResultsOfAKeyOrACallback(string $macro, string $expected): void
    {
        $items = collect([['price' => null], ['price' => Money::EUR('2.00')], [], ['price' => Money::EUR('1.00')], null]);

        $this->assertSame($expected, $items->{$macro}('price')?->getDecimal());
        $this->assertSame($expected, $items->{$macro}(fn (?array $item) => $item['price'] ?? null)?->getDecimal());
    }

    #[TestWith(['sumMoney'])]
    #[TestWith(['minMoney'])]
    #[TestWith(['maxMoney'])]
    #[TestWith(['avgMoney'])]
    public function testReturnsNullWhenAKeyOrACallbackGivesNoMoney(string $macro): void
    {
        $items = collect([['price' => null], [], null]);

        $this->assertNull($items->{$macro}('price'));
        $this->assertNull($items->{$macro}(fn (): null => null));
        $this->assertNull(collect()->{$macro}('price'));
        $this->assertNull(collect()->{$macro}(fn (Money $price): Money => $price));
    }

    #[TestWith(['sumMoney', '3.00'])]
    #[TestWith(['minMoney', '1.00'])]
    #[TestWith(['maxMoney', '2.00'])]
    #[TestWith(['avgMoney', '1.50'])]
    public function testTreatsANullArgumentAsNoArgument(string $macro, string $expected): void
    {
        $prices = collect(['first' => Money::EUR('2.00'), 'second' => null, 7 => Money::EUR('1.00')]);

        $this->assertSame($expected, $prices->{$macro}(null)?->getDecimal());
    }

    #[TestWith(['sumMoney', '3.00'])]
    #[TestWith(['minMoney', '1.00'])]
    #[TestWith(['maxMoney', '2.00'])]
    #[TestWith(['avgMoney', '1.50'])]
    public function testTreatsAStringAsAKeyEvenIfItIsAFunctionName(string $macro, string $expected): void
    {
        $items = collect([['count' => Money::EUR('2.00')], ['count' => Money::EUR('1.00')]]);

        $this->assertSame($expected, $items->{$macro}('count')?->getDecimal());
    }

    #[TestWith(['sumMoney'])]
    #[TestWith(['minMoney'])]
    #[TestWith(['maxMoney'])]
    #[TestWith(['avgMoney'])]
    public function testThrowsForMoneyOfAKeyOrACallbackInDifferentCurrencies(string $macro): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "EUR", "USD" given.');

        collect([['price' => Money::EUR('1.00')], ['price' => Money::USD('2.00')]])->{$macro}('price');
    }

    public function testIsRegisteredOnTheCollection(): void
    {
        $this->assertTrue(Collection::hasMacro('sumMoney'));
        $this->assertTrue(Collection::hasMacro('minMoney'));
        $this->assertTrue(Collection::hasMacro('maxMoney'));
        $this->assertTrue(Collection::hasMacro('avgMoney'));
    }
}
