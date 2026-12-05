<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\App;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Percent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleMoney;

/**
 * Money of the live state of MoneyInput for computed fields, see docs/integrations/filament.md,
 * "Computed fields".
 */
final class MoneyInputMoneyOfTest extends MoneyInputTestCase
{
    #[DataProvider('dataReadsTheStateAsMoneyProvider')]
    public function testReadsTheStateAsMoney(mixed $state, string $decimal): void
    {
        App::setLocale('cs');

        $this->assertEquals(Money::CZK($decimal), MoneyInput::moneyOf($state, 'CZK'));
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function dataReadsTheStateAsMoneyProvider(): iterable
    {
        yield 'input in the locale' => ['1 234,56', '1234.56'];
        yield 'input with the currency' => ['1 234,56 Kč', '1234.56'];
        yield 'input with zeros beyond the precision' => ['1,230', '1.23'];
        yield 'integer' => [1500, '1500'];
        yield 'float' => [1234.5, '1234.50'];
    }

    #[DataProvider('dataReturnsNullForAnEmptyOrInvalidStateProvider')]
    public function testReturnsNullForAnEmptyOrInvalidState(mixed $state): void
    {
        App::setLocale('cs');

        $this->assertNull(MoneyInput::moneyOf($state, 'CZK'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function dataReturnsNullForAnEmptyOrInvalidStateProvider(): iterable
    {
        yield 'null' => [null];
        yield 'empty input' => [''];
        yield 'minus sign being typed' => ['-'];
        yield 'not a number' => ['abc'];
        yield 'input with non-zero digits beyond the precision' => ['12,345'];
        yield 'input in another locale' => ['1,234.56'];
        yield 'float with non-zero digits beyond the precision' => [19.999];
        yield 'float that is not finite' => [INF];
        yield 'boolean' => [true];
        yield 'array' => [['decimal' => '12.50', 'currency' => 'CZK']];
    }

    public function testReadsTheInputInTheLocaleOfTheApplication(): void
    {
        App::setLocale('en');

        $this->assertEquals(Money::CZK('1234.56'), MoneyInput::moneyOf('1,234.56', 'CZK'));
        $this->assertNull(MoneyInput::moneyOf('1 234,56', 'CZK'));
    }

    public function testReturnsMoneyOfTheStateAsItIs(): void
    {
        $money = Money::CZK('1234.56');
        $subclass = TestExampleMoney::CZK('12.50');

        $this->assertSame($money, MoneyInput::moneyOf($money, 'CZK'));
        // a subclass of Money is kept
        $this->assertSame($subclass, MoneyInput::moneyOf($subclass, 'CZK'));
    }

    public function testReturnsMoneyOfAnotherImplementationOfTheContractAsMoney(): void
    {
        // an implementation of the contract that does not extend Money, e.g. of a custom cast
        $state = $this->createStub(Contracts\Money::class);
        $state->method('getCents')->willReturn('1250');
        $state->method('getCurrency')->willReturn(Currency::of('CZK'));

        $money = MoneyInput::moneyOf($state, 'CZK');

        $this->assertInstanceOf(Money::class, $money);
        $this->assertSame('12.50', $money->getDecimal());
        $this->assertSame(Currency::of('CZK'), $money->getCurrency());
    }

    public function testThrowsForMoneyInAnotherCurrency(): void
    {
        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "CZK", "EUR" given.');

        $money = MoneyInput::moneyOf(Money::EUR('12.50'), 'CZK');
    }

    #[TestWith([null])]
    #[TestWith(['12,50'])]
    public function testThrowsForAnInvalidCurrency(mixed $state): void
    {
        // an error of the program, not of the state, so it throws also for an empty state
        $this->expectException(InvalidCurrencyException::class);

        $money = MoneyInput::moneyOf($state, 'XX');
    }

    #[DataProvider('dataComputesAFieldFromTheLiveStateProvider')]
    public function testComputesAFieldFromTheLiveState(string $input, string $tax): void
    {
        App::setLocale('cs');

        self::form(static fn (): array => [
            MoneyInput::make('tax_base')
                ->currency('CZK')
                ->live(onBlur: true)
                ->afterStateUpdated(static fn (Get $get, Set $set) => $set(
                    'tax',
                    (MoneyInput::moneyOf($get('tax_base'), 'CZK') ?? Money::zero('CZK'))->multiply(new Percent('21')),
                )),
            MoneyInput::make('tax')->currency('CZK')->readOnly(),
        ])
            ->set('data.tax_base', $input)
            ->assertSet('data.tax', $tax);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dataComputesAFieldFromTheLiveStateProvider(): iterable
    {
        yield 'valid input' => ['1 000', '210,00'];
        yield 'input being typed' => ['-', '0,00'];
        yield 'invalid input' => ['12,345', '0,00'];
        yield 'empty input' => ['', '0,00'];
    }
}
