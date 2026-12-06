<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\App;
use JosefTraxler\LaravelMoney\Money;
use Livewire\Livewire;
use Tests\Application\Filament\Components\LabeledCurrencyPaymentForm;
use Tests\Application\Filament\Enums\LabeledCurrency;

/**
 * The enum of currencies with the label of Filament, given to a select as it is
 * (docs/integrations/filament.md, "The currency").
 */
final class LabeledCurrencyEnumTest extends FilamentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // the application is created for each test, so the locale is not restored
        App::setLocale('en');
    }

    public function testIsLabeledByTheNameOfTheCurrencyInTheLocaleOfTheApplication(): void
    {
        $this->assertSame('Czech Koruna', LabeledCurrency::CZK->getLabel());

        App::setLocale('cs');

        $this->assertSame('česká koruna', LabeledCurrency::CZK->getLabel());
        $this->assertSame('Kč', LabeledCurrency::CZK->getSymbol());
    }

    public function testIsGivenToASelectAsItIs(): void
    {
        $test = Livewire::test(LabeledCurrencyPaymentForm::class)
            ->assertFormFieldExists('currency', static fn (Select $field): bool => $field->getOptions() === [
                'CZK' => 'Czech Koruna',
                'EUR' => 'Euro',
                'JPY' => 'Japanese Yen',
            ])
            ->fillForm(['currency' => 'JPY', 'price' => '1,500'])
            ->call('save')
            ->assertHasNoFormErrors();

        $saved = (array) $test->get('saved');
        $this->assertSame(LabeledCurrency::JPY, $saved['currency']);
        $this->assertInstanceOf(Money::class, $saved['price']);
        $this->assertSame('1500', $saved['price']->getDecimal());
        $this->assertSame('JPY', $saved['price']->getCurrency()->getCode());
    }
}
