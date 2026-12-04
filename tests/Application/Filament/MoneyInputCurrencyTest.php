<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use JosefTraxler\LaravelMoney\Contracts\Currencyable;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Application\Filament\Models\Order;
use Tests\Application\Filament\Models\Product;
use Tests\Examples\TestExampleCurrencyEnum;
use Tests\Examples\TestExampleStatusEnum;

/**
 * The currency of MoneyInput, given, from another field, from the money cast of the model or the default one,
 * and its showing, see docs/integrations/filament.md, "MoneyInput".
 */
final class MoneyInputCurrencyTest extends MoneyInputTestCase
{
    /**
     * @param string|Currencyable|Closure(): string $currency
     */
    #[DataProvider('dataTakesTheGivenCurrencyProvider')]
    public function testTakesTheGivenCurrency(string|Currencyable|Closure $currency): void
    {
        $test = self::form(static fn (): array => [MoneyInput::make('price')->currency($currency)])
            ->set('data.price', '1,500')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['price' => Money::JPY('1500')], $test->get('saved'));
    }

    /**
     * @return iterable<string, array{string|Currencyable|Closure(): string}>
     */
    public static function dataTakesTheGivenCurrencyProvider(): iterable
    {
        yield 'code' => ['JPY'];
        yield 'lowercase code' => ['jpy'];
        yield 'Currencyable' => [TestExampleCurrencyEnum::JPY];
        yield 'closure' => [static fn (): string => 'JPY'];
    }

    #[DataProvider('dataFailsForAnInvalidCurrencyProvider')]
    public function testFailsForAnInvalidCurrency(?string $currency): void
    {
        $test = self::form(static fn (): array => [MoneyInput::make('price')->currency(static fn (): ?string => $currency)])
            ->set('data.price', '19.99')
            ->call('save')
            ->assertHasFormErrors(['price']);

        $this->assertSame(['The price field has an invalid currency.'], $test->errors()->get('data.price'));
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function dataFailsForAnInvalidCurrencyProvider(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'not a currency code' => ['EURO'];
    }

    #[DataProvider('dataTakesTheCurrencyOfAnotherFieldProvider')]
    public function testTakesTheCurrencyOfAnotherField(string $currency, string $input, string $decimal): void
    {
        $test = self::form(static fn (): array => [
            Select::make('currency')->options(['EUR' => 'Euro', 'JPY' => 'Japanese yen', 'BHD' => 'Bahraini dinar']),
            MoneyInput::make('price')->currencyField('currency'),
        ])
            ->set('data.currency', $currency)
            ->set('data.price', $input)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['currency' => $currency, 'price' => Money::fromDecimal($decimal, $currency)], $test->get('saved'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function dataTakesTheCurrencyOfAnotherFieldProvider(): iterable
    {
        yield 'EUR' => ['EUR', '1,234.56', '1234.56'];
        yield 'JPY' => ['JPY', '1,500', '1500'];
        yield 'BHD' => ['BHD', '1,234.567', '1234.567'];
    }

    #[DataProvider('dataTakesTheCurrencyOfASelectOfAnEnumProvider')]
    public function testTakesTheCurrencyOfASelectOfAnEnum(string $enum): void
    {
        // Filament casts the state of the select to the case of the enum
        $test = self::form(static fn (): array => [
            Select::make('currency')->options($enum),
            MoneyInput::make('price')->currencyField('currency'),
        ])
            ->set('data.currency', 'EUR')
            ->set('data.price', '19.99')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['currency' => $enum::from('EUR'), 'price' => Money::EUR('19.99')], $test->get('saved'));
    }

    /**
     * @return iterable<string, array{class-string<\BackedEnum>}>
     */
    public static function dataTakesTheCurrencyOfASelectOfAnEnumProvider(): iterable
    {
        yield 'Currencyable' => [TestExampleCurrencyEnum::class];
        // read by its value
        yield 'without Currencyable' => [TestExampleStatusEnum::class];
    }

    public function testFailsWithoutTheCurrencyOfAnotherField(): void
    {
        $test = self::form(static fn (): array => [
            Select::make('currency')->options(['EUR' => 'Euro'])->required(),
            MoneyInput::make('price')->currencyField('currency'),
        ])
            ->set('data.price', '19.99')
            ->call('save')
            ->assertHasFormErrors(['currency' => 'required', 'price']);

        $this->assertSame(['The price field has an invalid currency.'], $test->errors()->get('data.price'));
    }

    public function testReadsTheItemsOfARepeaterInTheirCurrencies(): void
    {
        App::setLocale('cs');

        $test = self::form(static fn (): array => [
            Repeater::make('items')
                ->schema([
                    Select::make('currency')->options(['EUR' => 'Euro', 'JPY' => 'Japanese yen']),
                    MoneyInput::make('price')->currencyField('currency')->greaterThan(0),
                ])
                ->defaultItems(0),
        ])
            ->fillForm(['items' => [
                'eur' => ['currency' => 'EUR', 'price' => '1 234,5'],
                'jpy' => ['currency' => 'JPY', 'price' => '1 500'],
            ]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(
            ['items' => [
                ['currency' => 'EUR', 'price' => Money::EUR('1234.50')],
                ['currency' => 'JPY', 'price' => Money::JPY('1500')],
            ]],
            $test->get('saved'),
        );
    }

    public function testValidatesTheItemsOfARepeaterInTheirCurrencies(): void
    {
        App::setLocale('cs');

        $test = self::form(static fn (): array => [
            Repeater::make('items')
                ->schema([
                    Select::make('currency')->options(['EUR' => 'Euro', 'JPY' => 'Japanese yen']),
                    MoneyInput::make('price')->currencyField('currency')->greaterThan(0),
                ])
                ->defaultItems(0),
        ])
            ->fillForm(['items' => [
                'eur' => ['currency' => 'EUR', 'price' => '7,5'],
                'jpy' => ['currency' => 'JPY', 'price' => '7,5'],
                'zero' => ['currency' => 'JPY', 'price' => '0'],
            ]])
            ->call('save')
            ->assertHasFormErrors(['items.jpy.price', 'items.zero.price']);

        $this->assertSame([], $test->errors()->get('data.items.eur.price'));
        $this->assertSame(['Pole price musí být v JPY celé číslo.'], $test->errors()->get('data.items.jpy.price'));
        $this->assertSame(["Pole price musí být větší než 0\u{00A0}JP¥."], $test->errors()->get('data.items.zero.price'));
    }

    public function testTakesTheFixedCurrencyOfTheCast(): void
    {
        $test = self::form(static fn (): array => [MoneyInput::make('price'), MoneyInput::make('fee')], Product::class)
            ->set('data.price', '1,234.56')
            ->set('data.fee', '1.5')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['price' => Money::EUR('1234.56'), 'fee' => Money::EUR('1.50')], $test->get('saved'));
    }

    public function testTakesTheCurrencyOfTheCastInALayoutComponent(): void
    {
        $test = self::form(static fn (): array => [Section::make()->schema([MoneyInput::make('price')])], Product::class)
            ->set('data.price', '1,234.56')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['price' => Money::EUR('1234.56')], $test->get('saved'));
    }

    public function testTakesTheCurrencyColumnOfTheCastAsAFieldOfTheForm(): void
    {
        $test = self::form(static fn (): array => [
            Select::make('currency')->options(['EUR' => 'Euro', 'BHD' => 'Bahraini dinar']),
            MoneyInput::make('price'),
        ], Order::class)
            ->set('data.currency', 'BHD')
            ->set('data.price', '1,234.567')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['currency' => 'BHD', 'price' => Money::BHD('1234.567')], $test->get('saved'));
    }

    public function testFailsWithoutTheCurrencyColumnOfTheCast(): void
    {
        // a new record without the field of the currency column has no currency
        $test = self::form(static fn (): array => [MoneyInput::make('price')], Order::class)
            ->set('data.price', '19.99')
            ->call('save');

        $this->assertSame(['The price field has an invalid currency.'], $test->errors()->get('data.price'));
    }

    #[DataProvider('dataTakesTheDefaultCurrencyProvider')]
    public function testTakesTheDefaultCurrency(?string $model): void
    {
        Config::set('money.default_currency', 'CZK');

        $test = self::form(static fn (): array => [MoneyInput::make('currency')], $model)
            ->set('data.currency', '1,234.5')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['currency' => Money::CZK('1234.50')], $test->get('saved'));
    }

    /**
     * @return iterable<string, array{class-string<\Illuminate\Database\Eloquent\Model>|null}>
     */
    public static function dataTakesTheDefaultCurrencyProvider(): iterable
    {
        yield 'without a model' => [null];
        // the field of an attribute without a money cast
        yield 'attribute of a model without a money cast' => [Order::class];
    }

    public function testFailsWithoutADefaultCurrency(): void
    {
        $test = self::form(static fn (): array => [MoneyInput::make('price')])
            ->set('data.price', '19.99')
            ->call('save');

        $this->assertSame(['The price field has an invalid currency.'], $test->errors()->get('data.price'));
    }

    #[DataProvider('dataShowsTheCurrencyOnTheSideOfTheLocaleProvider')]
    public function testShowsTheCurrencyOnTheSideOfTheLocale(string $locale, ?string $prefix, ?string $suffix): void
    {
        App::setLocale($locale);

        self::form(static fn (): array => [MoneyInput::make('price')->currency('EUR')])
            ->assertFormFieldExists('price', static fn (MoneyInput $field): bool => $field->getPrefixLabel() === $prefix
                && $field->getSuffixLabel() === $suffix);
    }

    /**
     * @return iterable<string, array{string, string|null, string|null}>
     */
    public static function dataShowsTheCurrencyOnTheSideOfTheLocaleProvider(): iterable
    {
        yield 'before the amount in en' => ['en', '€', null];
        yield 'after the amount in cs' => ['cs', null, '€'];
        yield 'after the amount in de_DE' => ['de_DE', null, '€'];
        // a locale with another pattern of negative amounts
        yield 'before the amount in nl_NL' => ['nl_NL', '€', null];
    }

    /**
     * @param Closure(MoneyInput): MoneyInput $configure
     */
    #[DataProvider('dataShowsTheCurrencyAsConfiguredProvider')]
    public function testShowsTheCurrencyAsConfigured(Closure $configure, ?string $label): void
    {
        self::form(static fn (): array => [$configure(MoneyInput::make('price'))])
            ->assertFormFieldExists('price', static fn (MoneyInput $field): bool => $field->getPrefixLabel() === $label
                && $field->getSuffixLabel() === null
                && $field->getCurrencyLabel() === $label);
    }

    /**
     * @return iterable<string, array{Closure(MoneyInput): MoneyInput, string|null}>
     */
    public static function dataShowsTheCurrencyAsConfiguredProvider(): iterable
    {
        yield 'symbol' => [static fn (MoneyInput $field): MoneyInput => $field->currency('USD'), '$'];
        yield 'code' => [static fn (MoneyInput $field): MoneyInput => $field->currency('USD')->showCurrencyCode(), 'USD'];
        yield 'code turned off' => [static fn (MoneyInput $field): MoneyInput => $field->currency('USD')->showCurrencyCode(condition: false), '$'];
        yield 'hidden' => [static fn (MoneyInput $field): MoneyInput => $field->currency('USD')->showCurrency(condition: false), null];
        yield 'shown by a closure' => [static fn (MoneyInput $field): MoneyInput => $field->currency('USD')->showCurrency(static fn (): bool => true), '$'];
        yield 'no currency' => [static fn (MoneyInput $field): MoneyInput => $field, null];
    }

    public function testIsATextInputWithTheDecimalKeyboard(): void
    {
        // a number input would reject a decimal comma
        self::form(static fn (): array => [MoneyInput::make('price')->currency('EUR')])
            ->assertFormFieldExists('price', static fn (MoneyInput $field): bool => $field instanceof TextInput
                && $field->getType() === 'text'
                && $field->getInputMode() === 'decimal'
                && $field->getMinValue() === null
                && $field->getMaxValue() === null)
            ->assertSeeHtml('inputmode="decimal"');
    }
}
