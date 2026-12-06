<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\App;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The input of MoneyInput in the format of the locale and its validation by MoneyAmount, see
 * docs/integrations/filament.md, "MoneyInput".
 */
final class MoneyInputValidationTest extends MoneyInputTestCase
{
    #[DataProvider('dataReadsTheInputInTheLocaleProvider')]
    public function testReadsTheInputInTheLocale(string $locale, string $input, string $currency, string $decimal): void
    {
        App::setLocale($locale);

        $test = self::form(static fn (): array => [MoneyInput::make('price')->currency($currency)])
            ->set('data.price', $input)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['price' => Money::fromDecimal($decimal, $currency)], $test->get('saved'));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function dataReadsTheInputInTheLocaleProvider(): iterable
    {
        yield 'cs with a non-breaking space' => ['cs', "1\u{00A0}234,56", 'EUR', '1234.56'];
        yield 'cs with a narrow non-breaking space' => ['cs', "1\u{202F}234,56", 'EUR', '1234.56'];
        yield 'cs with a space' => ['cs', '1 234,56', 'EUR', '1234.56'];
        yield 'cs without grouping' => ['cs', '1234,5', 'EUR', '1234.50'];
        yield 'cs with a decimal point' => ['cs', '12.50', 'EUR', '12.50'];
        yield 'cs with the currency' => ['cs', '1 234,56 €', 'EUR', '1234.56'];
        yield 'cs negative' => ['cs', '-1 234,56', 'EUR', '-1234.56'];
        yield 'cs with zeros beyond the precision' => ['cs', '1,230', 'CZK', '1.23'];
        yield 'en' => ['en', '1,234.56', 'EUR', '1234.56'];
        yield 'en with the symbol' => ['en', '€1,234.56', 'EUR', '1234.56'];
        yield 'en without grouping' => ['en', '1234.5', 'EUR', '1234.50'];
        yield 'en surrounded by spaces' => ['en', ' 19.99 ', 'EUR', '19.99'];
        yield 'en in JPY' => ['en', '1,500', 'JPY', '1500'];
        yield 'en in BHD' => ['en', '1,234.567', 'BHD', '1234.567'];
        yield 'de_DE' => ['de_DE', '1.234,56', 'EUR', '1234.56'];
    }

    public function testFormatsMoneyAndNumbersOfTheState(): void
    {
        App::setLocale('cs');

        $test = self::form(static fn (): array => [
            MoneyInput::make('price')->currency('EUR')->default(Money::EUR('1234.5')),
            MoneyInput::make('fee')->currency('EUR')->default(1234.5),
            MoneyInput::make('total')->currency('JPY')->default(1500),
            // a number that is not an amount in the currency is written with its decimal places for the validation
            MoneyInput::make('discount')->currency('JPY')->default(7.5),
        ])
            ->assertSet('data.price', "1\u{00A0}234,50")
            ->assertSet('data.fee', "1\u{00A0}234,50")
            ->assertSet('data.total', "1\u{00A0}500")
            ->assertSet('data.discount', '7,5')
            ->call('save')
            ->assertHasFormErrors(['discount']);

        $this->assertSame(['Pole discount musí být v JPY celé číslo.'], $test->errors()->get('data.discount'));
    }

    /**
     * @param array<string, string> $errors
     */
    #[DataProvider('dataReportsTheDecimalPlacesOfANumberSetByTheApplicationProvider')]
    public function testReportsTheDecimalPlacesOfANumberSetByTheApplication(string $locale, float $number, string $currency, string $shown, string $error): void
    {
        App::setLocale($locale);

        // not read as another amount (e.g. 19999 in de) when the input is sent back by the browser
        $test = self::form(static fn (): array => [
            Select::make('preset')
                ->options(['fee' => 'Fee'])
                ->afterStateUpdated(static fn (Set $set) => $set('fee', $number)),
            MoneyInput::make('price')->currency($currency)->default($number),
            MoneyInput::make('fee')->currency($currency),
        ])
            ->set('data.preset', 'fee')
            ->assertSet('data.price', $shown)
            ->assertSet('data.fee', $shown)
            ->set('data.price', $shown)
            ->set('data.fee', $shown)
            ->call('save')
            ->assertHasFormErrors(['price', 'fee']);

        $this->assertSame([$error], $test->errors()->get('data.price'));
        $this->assertNull($test->get('saved'));
    }

    /**
     * @return iterable<string, array{string, float, string, string, string}>
     */
    public static function dataReportsTheDecimalPlacesOfANumberSetByTheApplicationProvider(): iterable
    {
        yield 'EUR in de_DE' => ['de_DE', 19.999, 'EUR', '19,999', 'The price field must have at most 2 decimal places in EUR.'];
        yield 'JPY in de_DE' => ['de_DE', 7.5, 'JPY', '7,5', 'The price field must be a whole number in JPY.'];
        yield 'EUR in en' => ['en', 19.999, 'EUR', '19.999', 'The price field must have at most 2 decimal places in EUR.'];
        yield 'negative EUR in cs' => ['cs', -12.345, 'EUR', '-12,345', 'Pole price může mít v EUR nejvýše 2 desetinná místa.'];
    }

    public function testReadsMoneyWrittenToTheStateDirectly(): void
    {
        // e.g. by the component itself, without the state cast of the field
        $test = self::form(static fn (): array => [MoneyInput::make('price')->currency('EUR')])
            ->set('data.price', Money::EUR('19.99'));

        $this->assertEquals(Money::EUR('19.99'), $test->instance()->form->getComponent('price')?->getState());
    }

    public function testKeepsAStringSetByTheApplicationAsAnInput(): void
    {
        App::setLocale('de_DE');

        // a string is an input in the format of the locale, "7.255" is 7255 in de, the application sets
        // money or a number instead
        $test = self::form(static fn (): array => [
            Select::make('preset')
                ->options(['fee' => 'Fee'])
                ->afterStateUpdated(static fn (Set $set) => $set('fee', '12.345')),
            MoneyInput::make('price')->currency('EUR')->default('7.255'),
            MoneyInput::make('fee')->currency('EUR'),
        ])
            ->set('data.preset', 'fee')
            ->assertSet('data.price', '7.255')
            ->assertSet('data.fee', '12.345')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['preset' => 'fee', 'price' => Money::EUR('7255'), 'fee' => Money::EUR('12345')], $test->get('saved'));
    }

    public function testThrowsForMoneyInAnotherCurrencySetByTheApplication(): void
    {
        // the money would be saved in the currency of the field
        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "EUR", "JPY" given.');

        self::form(static fn (): array => [
            Select::make('preset')
                ->options(['fee' => 'Fee'])
                ->afterStateUpdated(static fn (Set $set) => $set('price', Money::JPY('1500'))),
            MoneyInput::make('price')->currency('EUR'),
        ])
            ->set('data.preset', 'fee');
    }

    #[DataProvider('dataReadsANumberOfTheStateProvider')]
    public function testReadsANumberOfTheState(int|float $number, string $currency, string $decimal): void
    {
        // e.g. a number sent by a modified request instead of the input of the browser
        $test = self::form(static fn (): array => [MoneyInput::make('price')->currency($currency)])
            ->set('data.price', $number)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['price' => Money::fromDecimal($decimal, $currency)], $test->get('saved'));
    }

    /**
     * @return iterable<string, array{int|float, string, string}>
     */
    public static function dataReadsANumberOfTheStateProvider(): iterable
    {
        yield 'integer' => [1500, 'JPY', '1500'];
        yield 'float' => [19.99, 'EUR', '19.99'];
    }

    /**
     * @param int|float|array<mixed> $state
     */
    #[DataProvider('dataFailsForAnInvalidStateProvider')]
    public function testFailsForAnInvalidState(int|float|array $state, string $error): void
    {
        $test = self::form(static fn (): array => [MoneyInput::make('price')->currency('EUR')])
            ->set('data.price', $state)
            ->call('save')
            ->assertHasFormErrors(['price']);

        $this->assertContains($error, $test->errors()->get('data.price'));
        $this->assertNull($test->get('saved'));
    }

    /**
     * @return iterable<string, array{int|float|array<mixed>, string}>
     */
    public static function dataFailsForAnInvalidStateProvider(): iterable
    {
        // the float is not rounded, as by the rule money
        yield 'float with more decimal places' => [19.999, 'The price field must have at most 2 decimal places in EUR.'];
        yield 'array' => [['19.99'], 'The price field must be a number.'];
    }

    public function testKeepsAnEmptyOptionalField(): void
    {
        $test = self::form(static fn (): array => [MoneyInput::make('price')->currency('EUR')->greaterThan(0)])
            ->set('data.price', '')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['price' => null], $test->get('saved'));
    }

    public function testRequiresAnAmount(): void
    {
        $test = self::form(static fn (): array => [MoneyInput::make('price')->currency('EUR')->required()])
            ->call('save')
            ->assertHasFormErrors(['price' => 'required']);

        $this->assertNull($test->get('saved'));
    }

    #[DataProvider('dataFailsForAnInvalidInputProvider')]
    public function testFailsForAnInvalidInput(string $locale, string $input, string $currency, string $error): void
    {
        App::setLocale($locale);

        $test = self::form(static fn (): array => [MoneyInput::make('price')->currency($currency)])
            ->set('data.price', $input)
            ->call('save')
            ->assertHasFormErrors(['price']);

        $this->assertSame([$error], $test->errors()->get('data.price'));
        $this->assertNull($test->get('saved'));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function dataFailsForAnInvalidInputProvider(): iterable
    {
        yield 'not a number' => ['en', 'abc', 'EUR', 'The price field must be a number.'];
        yield 'more decimal places' => ['en', '7.255', 'EUR', 'The price field must have at most 2 decimal places in EUR.'];
        yield 'more decimal places with grouping' => ['en', '1,234.567', 'EUR', 'The price field must have at most 2 decimal places in EUR.'];
        yield 'decimal places in JPY' => ['en', '1,500.5', 'JPY', 'The price field must be a whole number in JPY.'];
        yield 'another currency' => ['en', '$19.99', 'EUR', 'The price field must be a number.'];
        yield 'invalid grouping' => ['en', '1,23.45', 'EUR', 'The price field must be a number.'];
        yield 'not a number in cs' => ['cs', 'abc', 'EUR', 'Pole price musí být číslo.'];
        yield 'more decimal places in cs' => ['cs', '7,255', 'EUR', 'Pole price může mít v EUR nejvýše 2 desetinná místa.'];
        yield 'more decimal places in cs with grouping' => ['cs', '1 234,567', 'EUR', 'Pole price může mít v EUR nejvýše 2 desetinná místa.'];
        // the dot may be the decimal separator as well as a grouping one
        yield 'ambiguous separator in cs' => ['cs', '1.000', 'EUR', 'Pole price musí být číslo.'];
        // read as 1234.5 in the number format of de_DE, not as 1.2345
        yield 'decimal point in de_DE' => ['de_DE', '1.234.5', 'EUR', 'The price field must be a number.'];
    }

    #[DataProvider('dataComparesTheAmountWithTheBoundsProvider')]
    public function testComparesTheAmountWithTheBounds(string $input, ?string $error): void
    {
        $test = self::form(static fn (): array => [
            MoneyInput::make('price')
                ->currency('EUR')
                ->greaterThan(0)
                ->lessThan('10000')
                ->minValue(0.5)
                ->maxValue(Money::EUR('5000')),
        ])
            ->set('data.price', $input)
            ->call('save');

        $this->assertSame($error === null ? [] : [$error], $test->errors()->get('data.price'));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function dataComparesTheAmountWithTheBoundsProvider(): iterable
    {
        yield 'within the bounds' => ['1,234.56', null];
        yield 'the minimum' => ['0.50', null];
        yield 'the maximum' => ['5,000', null];
        yield 'not greater than the bound' => ['0', 'The price field must be greater than €0.00.'];
        yield 'less than the minimum' => ['0.49', 'The price field must be at least €0.50.'];
        yield 'greater than the maximum' => ['5,000.01', 'The price field must not be greater than €5,000.00.'];
    }

    #[DataProvider('dataComparesTheAmountWithTheBoundsGreaterOrEqualAndLessProvider')]
    public function testComparesTheAmountWithTheBoundsGreaterOrEqualAndLess(string $input, ?string $error): void
    {
        $test = self::form(static fn (): array => [
            MoneyInput::make('price')->currency('EUR')->greaterThanOrEqual(1)->lessThan(10),
        ])
            ->set('data.price', $input)
            ->call('save');

        $this->assertSame($error === null ? [] : [$error], $test->errors()->get('data.price'));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function dataComparesTheAmountWithTheBoundsGreaterOrEqualAndLessProvider(): iterable
    {
        yield 'equal to the lower bound' => ['1', null];
        yield 'less than the lower bound' => ['0.99', 'The price field must be greater than or equal to €1.00.'];
        yield 'equal to the upper bound' => ['10', 'The price field must be less than €10.00.'];
    }

    public function testRemovesABound(): void
    {
        self::form(static fn (): array => [
            MoneyInput::make('price')->currency('EUR')->greaterThan(0)->greaterThan(null),
        ])
            ->set('data.price', '0')
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function testShowsTheBoundInTheLocale(): void
    {
        App::setLocale('cs');

        $test = self::form(static fn (): array => [MoneyInput::make('price')->currency('EUR')->maxValue(10000)])
            ->set('data.price', '10 000,01')
            ->call('save');

        $this->assertSame(["Pole price nesmí být větší než 10\u{00A0}000,00\u{00A0}€."], $test->errors()->get('data.price'));
    }

    public function testNamesTheFieldByItsLabel(): void
    {
        $test = self::form(static fn (): array => [MoneyInput::make('price')->label('Unit price')->currency('EUR')->greaterThan(0)])
            ->set('data.price', '0')
            ->call('save');

        $this->assertSame(['The unit price field must be greater than €0.00.'], $test->errors()->get('data.price'));
    }

    /**
     * @param array<string, string> $state
     */
    #[DataProvider('dataComparesTheAmountWithAnotherFieldProvider')]
    public function testComparesTheAmountWithAnotherField(string $bound, array $state, ?string $error): void
    {
        $test = self::form(static fn (): array => [
            MoneyInput::make('total')->currency('EUR'),
            MoneyInput::make('paid')
                ->currency('EUR')
                ->lessThanOrEqual($bound === 'field' ? MoneyAmount::field('total') : static fn (Get $get): mixed => $get('total')),
        ])
            ->set('data.total', $state['total'])
            ->set('data.paid', $state['paid'])
            ->call('save');

        $this->assertSame($error === null ? [] : [$error], $test->errors()->get('data.paid'));
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string|null}>
     */
    public static function dataComparesTheAmountWithAnotherFieldProvider(): iterable
    {
        foreach (['field', 'closure'] as $bound) {
            yield "$bound, less" => [$bound, ['total' => '1,234.56', 'paid' => '1,000'], null];
            yield "$bound, equal" => [$bound, ['total' => '1,234.56', 'paid' => '1234.56'], null];
            yield "$bound, greater" => [$bound, ['total' => '1,234.56', 'paid' => '1,234.57'], 'The paid field must be less than or equal to €1,234.56.'];
            // the other field reports its input, which skips the comparison
            yield "$bound, empty other field" => [$bound, ['total' => '', 'paid' => '1,000'], null];
            yield "$bound, invalid other field" => [$bound, ['total' => 'abc', 'paid' => '1,000'], 'The paid field cannot be compared with an invalid limit.'];
        }
    }

    public function testFailsForABoundInAnotherCurrency(): void
    {
        $test = self::form(static fn (): array => [MoneyInput::make('price')->currency('EUR')->maxValue(Money::USD('100'))])
            ->set('data.price', '10')
            ->call('save');

        $this->assertSame(['The price field has an invalid currency.'], $test->errors()->get('data.price'));
    }
}
