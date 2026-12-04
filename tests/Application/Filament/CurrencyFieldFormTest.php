<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Application\Filament\Components\DirectBoundPaymentForm;
use Tests\Application\Filament\Components\EnumPaymentForm;
use Tests\Application\Filament\Components\PaymentForm;
use Tests\Application\Filament\Components\RepeaterPaymentForm;
use Tests\Examples\TestExampleCurrencyEnum;
use Tests\Examples\TestExampleStatusEnum;

/**
 * The currency and a bound from another field of a form, see docs/integrations/filament.md,
 * "Currency from another field" and "Comparing with another field".
 */
final class CurrencyFieldFormTest extends FilamentTestCase
{
    /**
     * @param array<string, string> $state
     */
    #[DataProvider('dataPassesForAnAmountInTheSelectedCurrencyProvider')]
    public function testPassesForAnAmountInTheSelectedCurrency(array $state): void
    {
        $test = Livewire::test(PaymentForm::class)
            ->fillForm($state)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNotNull($test->get('saved'));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function dataPassesForAnAmountInTheSelectedCurrencyProvider(): iterable
    {
        yield 'EUR' => [['currency' => 'EUR', 'total' => '19.99', 'paid' => '19.99']];
        yield 'JPY' => [['currency' => 'JPY', 'total' => '1500', 'paid' => '1000']];
        yield 'BHD' => [['currency' => 'BHD', 'total' => '7.255', 'paid' => '0.001']];
        yield 'without the optional amount' => [['currency' => 'EUR', 'total' => '19.99', 'paid' => '']];
    }

    /**
     * @param array<string, string|null> $state
     * @param array<string, list<string>> $errors
     */
    #[DataProvider('dataFailsForAnInvalidAmountProvider')]
    public function testFailsForAnInvalidAmount(array $state, array $errors): void
    {
        $test = Livewire::test(PaymentForm::class)
            ->fillForm($state)
            ->call('save')
            ->assertHasFormErrors(array_keys($errors));

        foreach ($errors as $field => $messages) {
            $this->assertSame($messages, $test->errors()->get('data.' . $field), $field);
        }
        $this->assertNull($test->get('saved'));
    }

    /**
     * @return iterable<string, array{array<string, string|null>, array<string, list<string>>}>
     */
    public static function dataFailsForAnInvalidAmountProvider(): iterable
    {
        yield 'more decimal places than EUR' => [
            ['currency' => 'EUR', 'total' => '7.255'],
            ['total' => ['The total field must have at most 2 decimal places in EUR.']],
        ];
        yield 'decimal places in JPY' => [
            ['currency' => 'JPY', 'total' => '7.5'],
            ['total' => ['The total field must be a whole number in JPY.']],
        ];
        yield 'more decimal places than BHD' => [
            ['currency' => 'BHD', 'total' => '7.2555'],
            ['total' => ['The total field must have at most 3 decimal places in BHD.']],
        ];
        yield 'amount not greater than the bound' => [
            ['currency' => 'JPY', 'total' => '0'],
            ['total' => ['The total field must be greater than ¥0.']],
        ];
        yield 'missing currency' => [
            ['currency' => null, 'total' => '19.99'],
            ['currency' => ['The currency field is required.'], 'total' => ['The total field has an invalid currency.']],
        ];
        // e.g. a state modified in the browser, the rule fails instead of throwing
        yield 'not a currency code' => [
            ['currency' => 'EURO', 'total' => '19.99'],
            ['currency' => ['The selected currency is invalid.'], 'total' => ['The total field has an invalid currency.']],
        ];
        yield 'amount greater than another field' => [
            ['currency' => 'EUR', 'total' => '100', 'paid' => '100.01'],
            ['paid' => ['The paid field must be less than or equal to €100.00.']],
        ];
        yield 'amount not greater than the bound and another field' => [
            ['currency' => 'EUR', 'total' => '100', 'paid' => '0'],
            ['paid' => ['The paid field must be greater than €0.00.']],
        ];
        // Get returns the state cast by numeric() to a float, an input that is not a number is 0
        yield 'other field not a number' => [
            ['currency' => 'EUR', 'total' => 'abc', 'paid' => '10'],
            ['total' => ['The total field must be a number.'], 'paid' => ['The paid field must be less than or equal to €0.00.']],
        ];
    }

    public function testPassesForACurrencyFromAnEnum(): void
    {
        $test = Livewire::test(EnumPaymentForm::class)
            ->fillForm(['currency' => 'JPY', 'price' => '1500', 'fee_currency' => 'EUR', 'fee' => '1.50'])
            ->call('save')
            ->assertHasNoFormErrors();

        // the state of the select is cast to the case of the enum
        $this->assertSame(
            ['currency' => TestExampleCurrencyEnum::JPY, 'fee_currency' => TestExampleStatusEnum::EUR],
            array_intersect_key((array) $test->get('saved'), ['currency' => true, 'fee_currency' => true]),
        );
    }

    #[DataProvider('dataFailsForAnAmountInACurrencyFromAnEnumProvider')]
    public function testFailsForAnAmountInACurrencyFromAnEnum(string $field, string $error): void
    {
        $test = Livewire::test(EnumPaymentForm::class)
            ->fillForm(['currency' => 'JPY', 'price' => '7.5', 'fee_currency' => 'EUR', 'fee' => '1.505'])
            ->call('save');

        $this->assertSame([$error], $test->errors()->get('data.' . $field));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dataFailsForAnAmountInACurrencyFromAnEnumProvider(): iterable
    {
        yield 'Currencyable' => ['price', 'The price field must be a whole number in JPY.'];
        yield 'enum without Currencyable' => ['fee', 'The fee field must have at most 2 decimal places in EUR.'];
    }

    public function testFailsForAValueThatIsNotACaseOfTheEnum(): void
    {
        // the select validates the value against the cases of the enum, the state is null for the rule
        $test = Livewire::test(EnumPaymentForm::class)
            ->fillForm(['currency' => 'XYZ', 'price' => '1500', 'fee_currency' => 'USD', 'fee' => '1.50'])
            ->call('save')
            ->assertHasFormErrors(['currency', 'fee_currency']);

        $this->assertSame(['The price field has an invalid currency.'], $test->errors()->get('data.price'));
        $this->assertSame(['The fee field has an invalid currency.'], $test->errors()->get('data.fee'));
    }

    public function testValidatesAnItemOfARepeaterInItsCurrency(): void
    {
        $test = Livewire::test(RepeaterPaymentForm::class)
            ->fillForm(['items' => [
                'eur' => ['currency' => 'EUR', 'price' => '7.5'],
                'jpy' => ['currency' => 'JPY', 'price' => '7.5'],
                'bhd' => ['currency' => 'BHD', 'price' => '7.255'],
            ]])
            ->call('save')
            ->assertHasFormErrors(['items.jpy.price']);

        $this->assertSame(['The price field must be a whole number in JPY.'], $test->errors()->get('data.items.jpy.price'));
        $this->assertSame([], $test->errors()->get('data.items.eur.price'));
        $this->assertSame([], $test->errors()->get('data.items.bhd.price'));
    }

    public function testPassesForItemsOfARepeaterInTheirCurrencies(): void
    {
        $test = Livewire::test(RepeaterPaymentForm::class)
            ->fillForm(['items' => [
                'eur' => ['currency' => 'EUR', 'price' => '7.5'],
                'jpy' => ['currency' => 'JPY', 'price' => '1500'],
            ]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNotNull($test->get('saved'));
    }

    public function testThrowsForAnInvalidBoundGivenDirectly(): void
    {
        // the bound given directly is checked when the rule is created, a callback is evaluated by the validation
        $this->expectException(InvalidNumberException::class);

        Livewire::test(DirectBoundPaymentForm::class)
            ->fillForm(['total' => 'abc', 'paid' => '10'])
            ->call('save');
    }
}
