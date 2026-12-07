<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Http\Request;
use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleCurrencyEnum;
use Tests\TestCase;

final class RequestMoneyMacroTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->app->make('config')->set('money.default_currency', null);

        parent::tearDown();
    }

    public function testCreatesMoneyInGivenCurrency(): void
    {
        $request = Request::create('/', 'POST', ['price' => '19.99']);

        $this->assertEquals(Money::EUR('19.99'), $request->money('price', 'EUR'));
        $this->assertEquals(Money::JPY('20'), Request::create('/', 'POST', ['price' => '20'])->money('price', TestExampleCurrencyEnum::JPY));
    }

    public function testCreatesMoneyInCurrencyOfField(): void
    {
        $request = Request::create('/', 'POST', ['payment' => ['amount' => '12.345', 'currency' => 'BHD']]);

        $this->assertEquals(Money::BHD('12.345'), $request->money('payment.amount', currencyField: 'payment.currency'));
    }

    public function testCreatesMoneyInDefaultCurrency(): void
    {
        $this->app->make('config')->set('money.default_currency', 'CZK');

        $this->assertEquals(Money::CZK('100'), Request::create('/', 'POST', ['price' => '100'])->money('price'));
    }

    public function testCreatesMoneyFromJson(): void
    {
        $request = Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{"price": 19.99, "count": 3}');

        $this->assertEquals(Money::EUR('19.99'), $request->money('price', 'EUR'));
        $this->assertEquals(Money::EUR('3'), $request->money('count', 'EUR'));
    }

    public function testCreatesMoneyFromAmountInLocale(): void
    {
        $request = Request::create('/', 'POST', ['price' => '1.234,50', 'paid' => '1.234', 'paid_currency' => 'JPY']);

        $this->assertEquals(Money::EUR('1234.50'), $request->money('price', 'EUR', locale: 'de'));
        $this->assertEquals(Money::JPY('1234'), $request->money('paid', currencyField: 'paid_currency', locale: 'de'));
        $this->assertNull($request->money('discount', 'EUR', locale: 'de'));
    }

    public function testCreatesMoneyFromNumberWithLocale(): void
    {
        $request = Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{"price": 1234.5}');

        $this->assertEquals(Money::EUR('1234.50'), $request->money('price', 'EUR', locale: 'de'));
    }

    #[TestWith(['1234.50'])]
    #[TestWith(['1.234,567'])]
    #[TestWith(['abc'])]
    public function testThrowsForAmountNotInLocale(string $amount): void
    {
        $this->expectException(InvalidNumberException::class);

        Request::create('/', 'POST', ['price' => $amount])->money('price', 'EUR', locale: 'de');
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('dataReturnsNullForEmptyAmountProvider')]
    public function testReturnsNullForEmptyAmount(array $input): void
    {
        $this->assertNull(Request::create('/', 'POST', $input)->money('price', 'EUR'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function dataReturnsNullForEmptyAmountProvider(): iterable
    {
        yield 'missing' => [[]];
        yield 'null' => [['price' => null]];
        yield 'empty string' => [['price' => '']];
    }

    public function testThrowsWithoutDefaultCurrency(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        Request::create('/', 'POST', ['price' => '1'])->money('price');
    }

    /**
     * @param array<string, mixed> $input
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('dataThrowsForInvalidInputProvider')]
    public function testThrowsForInvalidInput(array $input, string $exception): void
    {
        $this->expectException($exception);

        Request::create('/', 'POST', $input)->money('price', currencyField: 'currency');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, class-string<\Throwable>}>
     */
    public static function dataThrowsForInvalidInputProvider(): iterable
    {
        yield 'more decimal places' => [['price' => '19.999', 'currency' => 'EUR'], InvalidNumberException::class];
        yield 'not a number' => [['price' => 'abc', 'currency' => 'EUR'], InvalidNumberException::class];
        yield 'array amount' => [['price' => ['1'], 'currency' => 'EUR'], InvalidNumberException::class];
        yield 'missing currency' => [['price' => '1'], InvalidCurrencyException::class];
        yield 'empty currency' => [['price' => '1', 'currency' => ''], InvalidCurrencyException::class];
        yield 'invalid currency' => [['price' => '1', 'currency' => 'EURO'], InvalidCurrencyException::class];
        yield 'array currency' => [['price' => '1', 'currency' => ['EUR']], InvalidCurrencyException::class];
    }
}
