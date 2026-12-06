<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Schema;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Facades\MoneyFormatter as MoneyFormatterFacade;
use JosefTraxler\LaravelMoney\Formatters\MoneyFormatter;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Application\Filament\Components\AccountingMoneyInput;
use Tests\Application\Filament\Components\MarkedMoneyInput;
use Tests\Application\Filament\Models\Product;

/**
 * The parsing and the formatting of the amount of MoneyInput replaced by closures of the field, by a custom field
 * and by the bound parser and formatter, and the locale of the field, see docs/integrations/filament.md,
 * "Custom parsing and formatting".
 */
final class MoneyInputCustomAmountTest extends MoneyInputTestCase
{
    public function testReadsAndWritesTheAmountByClosures(): void
    {
        $test = self::form(static fn (): array => [
            MoneyInput::make('price')
                ->currency('EUR')
                ->default(Money::EUR('1234.5'))
                ->parseAmountUsing(static fn (string $input): ?string => preg_match('/^-?\d+(\.\d+)?\z/', $input) === 1 ? $input : null)
                ->formatAmountUsing(static fn (Money $money): string => $money->getDecimal()),
        ])
            ->assertSet('data.price', '1234.50')
            ->set('data.price', '19.9')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['price' => Money::EUR('19.90')], $test->get('saved'));
    }

    /**
     * @param list<string> $errors
     */
    #[DataProvider('dataValidatesTheDecimalOfAClosureProvider')]
    public function testValidatesTheDecimalOfAClosure(string $input, array $errors): void
    {
        $test = self::form(static fn (): array => [
            MoneyInput::make('price')
                ->currency('EUR')
                ->greaterThan(0)
                ->parseAmountUsing(static fn (string $input): ?string => match ($input) {
                    'seven' => '7.255',
                    'one' => '1',
                    'minus one' => '-1',
                    'scientific' => '1e2',
                    'thrown' => throw InvalidNumberException::becauseAmountIsNotInLocaleFormat($input, 'en'),
                    default => null,
                }),
        ])
            ->set('data.price', $input)
            ->call('save');

        $this->assertSame($errors, $test->errors()->get('data.price'));
        // the state is money only for a valid amount in the currency
        $this->assertSame($input === 'one' || $input === 'minus one', $test->instance()->form->getComponent('price')?->getState() instanceof Money);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function dataValidatesTheDecimalOfAClosureProvider(): iterable
    {
        yield 'a valid decimal' => ['one', []];
        yield 'out of the bounds' => ['minus one', ['The price field must be greater than €0.00.']];
        yield 'more decimal places than the currency' => ['seven', ['The price field must have at most 2 decimal places in EUR.']];
        yield 'not in decimal notation' => ['scientific', ['The price field must be a number.']];
        yield 'null' => ['abc', ['The price field must be a number.']];
        yield 'InvalidNumberException' => ['thrown', ['The price field must be a number.']];
    }

    /**
     * @param list<string> $errors
     */
    #[DataProvider('dataReadsANumberReturnedByAClosureProvider')]
    public function testReadsANumberReturnedByAClosure(int|float $number, string $currency, ?string $saved, array $errors): void
    {
        $test = self::form(static fn (): array => [
            MoneyInput::make('price')->currency($currency)->parseAmountUsing(static fn (): int|float => $number),
        ])
            ->set('data.price', 'any')
            ->call('save');

        $this->assertSame($errors, $test->errors()->get('data.price'));
        $this->assertEquals($saved === null ? null : ['price' => Money::fromDecimal($saved, $currency)], $test->get('saved'));
    }

    /**
     * @return iterable<string, array{int|float, string, string|null, list<string>}>
     */
    public static function dataReadsANumberReturnedByAClosureProvider(): iterable
    {
        yield 'integer' => [1500, 'JPY', '1500', []];
        yield 'float' => [19.99, 'EUR', '19.99', []];
        yield 'float with more decimal places' => [7.5, 'JPY', null, ['The price field must be a whole number in JPY.']];
        yield 'not finite' => [INF, 'EUR', null, ['The price field must be a number.']];
    }

    public function testWritesANumberWithMoreDecimalPlacesAsTheClosureReadsItBack(): void
    {
        App::setLocale('cs');

        // a comma is a grouping separator and a point the decimal one in any locale, "19,999" would be 19999
        $test = self::form(static fn (): array => [
            Select::make('preset')
                ->options(['fee' => 'Fee'])
                ->afterStateUpdated(static fn (Set $set) => $set('fee', 7.255)),
            MoneyInput::make('price')
                ->currency('EUR')
                ->default(19.999)
                ->parseAmountUsing(static fn (string $input): string => str_replace([',', ' '], '', $input)),
            MoneyInput::make('fee')
                ->currency('EUR')
                ->parseAmountUsing(static fn (string $input): string => str_replace([',', ' '], '', $input)),
            // the decimal separator of the locale, which the parser reads back
            MoneyInput::make('total')->currency('EUR')->default(19.999),
        ])
            ->set('data.preset', 'fee')
            ->assertSet('data.price', '19.999')
            ->assertSet('data.fee', '7.255')
            ->assertSet('data.total', '19,999')
            ->call('save')
            ->assertHasFormErrors(['price', 'fee', 'total']);

        $this->assertSame(['Pole price může mít v EUR nejvýše 2 desetinná místa.'], $test->errors()->get('data.price'));
        $this->assertSame(['Pole fee může mít v EUR nejvýše 2 desetinná místa.'], $test->errors()->get('data.fee'));
        $this->assertNull($test->get('saved'));
    }

    /**
     * @param Closure(string): ?string $parse
     */
    #[DataProvider('dataWritesANumberWithMoreDecimalPlacesThatTheClosureDoesNotReadBackProvider')]
    public function testWritesANumberWithMoreDecimalPlacesThatTheClosureDoesNotReadBack(Closure $parse, string $shown, string $error): void
    {
        App::setLocale('cs');

        $test = self::form(static fn (): array => [
            MoneyInput::make('price')->currency('EUR')->default(19.999)->parseAmountUsing($parse),
        ])
            ->assertSet('data.price', $shown)
            ->call('save')
            ->assertHasFormErrors(['price']);

        $this->assertSame([$error], $test->errors()->get('data.price'));
    }

    /**
     * @return iterable<string, array{Closure(string): ?string, string, string}>
     */
    public static function dataWritesANumberWithMoreDecimalPlacesThatTheClosureDoesNotReadBackProvider(): iterable
    {
        // the input that the parser does not read as an amount in the currency, rather than another amount
        yield 'not an amount' => [
            static fn (string $input): ?string => str_contains($input, ',') ? '1' : null,
            '19.999',
            'Pole price musí být číslo.',
        ];
        yield 'not in decimal notation' => [
            static fn (string $input): string => str_contains($input, ',') ? '1' : 'abc',
            '19.999',
            'Pole price musí být číslo.',
        ];
        yield 'with more decimal places than the currency' => [
            static fn (string $input): string => str_contains($input, ',') ? '1' : '19.9999',
            '19.999',
            'Pole price může mít v EUR nejvýše 2 desetinná místa.',
        ];
    }

    public function testGivesTheClosuresTheirArguments(): void
    {
        // the components are created by an arrow function, which captures a copy of an array
        /** @var \ArrayObject<int, array<string, mixed>> $calls */
        $calls = new \ArrayObject();
        $test = self::form(static fn (): array => [
            // the utilities of Filament are given too
            TextInput::make('note')->default('VAT included'),
            MoneyInput::make('price')
                ->currency('EUR')
                ->locale('cs')
                ->default(Money::EUR('12.5'))
                ->parseAmountUsing(static function (string $input, Contracts\Currency $currency, string $locale, Get $get) use ($calls): string {
                    $calls[] = ['input' => $input, 'currency' => $currency->getCode(), 'locale' => $locale, 'get' => $get('note')];
                    return '19.99';
                })
                ->formatAmountUsing(static function (Money $money, Contracts\Currency $currency, string $locale) use ($calls): string {
                    $calls[] = ['money' => $money, 'currency' => $currency->getCode(), 'locale' => $locale];
                    return 'twelve';
                }),
        ])
            ->assertSet('data.price', 'twelve')
            ->set('data.price', 'twenty')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['note' => 'VAT included', 'price' => Money::EUR('19.99')], $test->get('saved'));
        $this->assertEquals(['money' => Money::EUR('12.50'), 'currency' => 'EUR', 'locale' => 'cs'], $calls[0]);
        $this->assertContains(['input' => 'twenty', 'currency' => 'EUR', 'locale' => 'cs', 'get' => 'VAT included'], $calls->getArrayCopy());
    }

    public function testReadsAndWritesTheAmountByACustomField(): void
    {
        $test = self::form(static fn (): array => [
            AccountingMoneyInput::make('price')->currency('EUR')->default(Money::EUR('-1234.5')),
            AccountingMoneyInput::make('fee')->currency('EUR')->default(-7.5),
            AccountingMoneyInput::make('total')->currency('EUR')->default(Money::EUR('12')),
            AccountingMoneyInput::make('discount')->currency('EUR'),
        ])
            ->assertSet('data.price', '(1,234.50)')
            ->assertSet('data.fee', '(7.50)')
            ->assertSet('data.total', '12.00')
            // the decimal places beyond the precision are reported as by MoneyInput
            ->set('data.discount', '(12.345)')
            ->call('save')
            ->assertHasFormErrors(['discount']);

        $this->assertSame(['The discount field must have at most 2 decimal places in EUR.'], $test->errors()->get('data.discount'));

        $test->set('data.discount', '(12.34)')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals([
            'price' => Money::EUR('-1234.50'),
            'fee' => Money::EUR('-7.50'),
            'total' => Money::EUR('12.00'),
            'discount' => Money::EUR('-12.34'),
        ], $test->get('saved'));
    }

    /**
     * @param Closure(): MoneyInput $field
     */
    #[DataProvider('dataPrefersTheClosuresToTheCustomFieldToTheBoundParserAndFormatterProvider')]
    public function testPrefersTheClosuresToTheCustomFieldToTheBoundParserAndFormatter(Closure $field, string $mark): void
    {
        $this->app->instance(Contracts\AmountParser::class, new class () implements Contracts\AmountParser {
            public function parse(string $amount, Contracts\Currency $currency, string $locale): string
            {
                return preg_match('/^bound (\d+\.\d+)\z/', $amount, $matches) === 1
                    ? $matches[1]
                    : throw InvalidNumberException::becauseAmountIsNotInLocaleFormat($amount, $locale);
            }
        });
        $this->app->instance(Contracts\MoneyFormatter::class, new class () extends MoneyFormatter {
            public function humanReadableAmount(Contracts\Money $money, ?string $locale = null): string
            {
                return 'bound ' . $money->getDecimal();
            }
        });
        MoneyFormatterFacade::clearResolvedInstance(Contracts\MoneyFormatter::class);

        $test = self::form(static fn (): array => [$field()->default(Money::EUR('12.5'))])
            ->assertSet('data.price', $mark . ' 12.50');

        // only the parser of the field reads the input
        foreach (array_diff(['closure', 'subclass', 'bound'], [$mark]) as $other) {
            $test->set('data.price', $other . ' 7.25')
                ->call('save')
                ->assertHasFormErrors(['price']);
        }
        $test->set('data.price', $mark . ' 7.25')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['price' => Money::EUR('7.25')], $test->get('saved'));
    }

    /**
     * @return iterable<string, array{Closure(): MoneyInput, string}>
     */
    public static function dataPrefersTheClosuresToTheCustomFieldToTheBoundParserAndFormatterProvider(): iterable
    {
        $parse = static fn (string $input): ?string => preg_match('/^closure (.+)\z/', $input, $matches) === 1 ? $matches[1] : null;
        $format = static fn (Money $money): string => 'closure ' . $money->getDecimal();

        yield 'closures of a custom field' => [
            static fn (): MoneyInput => MarkedMoneyInput::make('price')->currency('EUR')->parseAmountUsing($parse)->formatAmountUsing($format),
            'closure',
        ];
        yield 'closures of MoneyInput' => [
            static fn (): MoneyInput => MoneyInput::make('price')->currency('EUR')->parseAmountUsing($parse)->formatAmountUsing($format),
            'closure',
        ];
        yield 'custom field' => [static fn (): MoneyInput => MarkedMoneyInput::make('price')->currency('EUR'), 'subclass'];
        yield 'closures removed' => [
            static fn (): MoneyInput => MarkedMoneyInput::make('price')
                ->currency('EUR')
                ->parseAmountUsing($parse)
                ->formatAmountUsing($format)
                ->parseAmountUsing(callback: null)
                ->formatAmountUsing(callback: null),
            'subclass',
        ];
        yield 'bound parser and formatter' => [static fn (): MoneyInput => MoneyInput::make('price')->currency('EUR'), 'bound'];
    }

    public function testSavesAnUnchangedRecordWhoseAmountTheParserReadsBack(): void
    {
        $product = $this->createProduct(Money::EUR('-1234.56'));

        $test = self::form(static fn (): array => [AccountingMoneyInput::make('price')], $product)
            ->assertSet('data.price', '(1,234.56)')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['price' => Money::EUR('-1234.56')], $test->get('saved'));
        $this->assertEquals(Money::EUR('-1234.56'), $product->fresh()?->price);
    }

    public function testFailsForAnUnchangedRecordWhoseAmountTheParserDoesNotReadBack(): void
    {
        $product = $this->createProduct(Money::EUR('1234.56'));

        // the formatter writes an amount that the default parser does not read
        $test = self::form(static fn (): array => [
            MoneyInput::make('price')->formatAmountUsing(static fn (Money $money): string => $money->getDecimal() . ' euros'),
        ], $product)
            ->assertSet('data.price', '1234.56 euros')
            ->call('save')
            ->assertHasFormErrors(['price']);

        $this->assertSame(['The price field must be a number.'], $test->errors()->get('data.price'));
        $this->assertEquals(Money::EUR('1234.56'), $product->fresh()?->price);
    }

    public function testReadsAndWritesTheAmountInTheLocaleOfTheField(): void
    {
        $test = self::form(static fn (): array => [
            MoneyInput::make('price')->currency('EUR')->locale('cs')->default(Money::EUR('1234.5')),
            // a number with more decimal places than the currency is written with the decimal separator of the field
            MoneyInput::make('fee')->currency('EUR')->locale(static fn (): string => 'de_DE')->default(19.999),
            MoneyInput::make('total')->currency('EUR')->locale(locale: null)->default(Money::EUR('1234.5')),
        ])
            ->assertSet('data.price', "1\u{00A0}234,50")
            ->assertSet('data.fee', '19,999')
            ->assertSet('data.total', '1,234.50')
            // the currency is on the side of the locale of the field
            ->assertFormFieldExists('price', static fn (MoneyInput $field): bool => $field->getPrefixLabel() === null
                && $field->getSuffixLabel() === '€'
                && $field->getLocale() === 'cs')
            ->assertFormFieldExists('total', static fn (MoneyInput $field): bool => $field->getPrefixLabel() === '€'
                && $field->getLocale() === 'en')
            ->set('data.price', '1 234,5')
            ->call('save')
            ->assertHasFormErrors(['fee']);

        // the messages are in the locale of the application
        $this->assertSame(['The fee field must have at most 2 decimal places in EUR.'], $test->errors()->get('data.fee'));

        $test->set('data.fee', '7,25')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals([
            'price' => Money::EUR('1234.50'),
            'fee' => Money::EUR('7.25'),
            'total' => Money::EUR('1234.50'),
        ], $test->get('saved'));
    }

    public function testConfiguresAllFieldsByConfigureUsing(): void
    {
        App::setLocale('cs');

        // the defaults of the application, e.g. in the method boot() of a service provider
        $test = MoneyInput::configureUsing(
            static fn (MoneyInput $input): MoneyInput => $input
                ->locale('en')
                ->formatAmountUsing(static fn (Money $money): string => $money->getDecimal()),
            during: fn () => self::form(static fn (): array => [
                MoneyInput::make('price')->currency('EUR')->default(Money::EUR('1234.5')),
                AccountingMoneyInput::make('fee')->currency('EUR')->default(Money::EUR('-7.5')),
                // a field overrides them
                MoneyInput::make('total')->currency('EUR')->locale('cs')->formatAmountUsing(callback: null)->default(Money::EUR('1234.5')),
            ])
                ->assertSet('data.price', '1234.50')
                ->assertSet('data.fee', '-7.50')
                ->assertSet('data.total', "1\u{00A0}234,50")
                ->set('data.price', '1,234.56')
                ->call('save')
                ->assertHasNoFormErrors(),
        );

        $this->assertEquals([
            'price' => Money::EUR('1234.56'),
            'fee' => Money::EUR('-7.50'),
            'total' => Money::EUR('1234.50'),
        ], $test->get('saved'));
    }

    private function createProduct(Money $price): Product
    {
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->decimal('price', 10, 2);
            $table->timestamps();
        });

        return Product::create(['price' => $price]);
    }
}
