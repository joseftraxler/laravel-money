<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use JosefTraxler\LaravelMoney\Money;
use Livewire\Livewire;
use Tests\Application\Filament\Components\OrderForm;
use Tests\Application\Filament\Models\Order;

/**
 * The form of a record with a money cast with a currency column, see docs/integrations/filament.md,
 * "Currency column".
 */
final class OrderFormTest extends FilamentTestCase
{
    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            $table->integer('price')->nullable();
            $table->string('currency', 3)->nullable();
            $table->timestamps();
        });

        $this->order = Order::create(['price' => Money::EUR('19.99')]);
    }

    public function testFillsTheFieldWithTheDecimalOfTheRecord(): void
    {
        Livewire::test(OrderForm::class, ['record' => $this->order])
            ->assertFormSet(['currency' => 'EUR', 'price' => '19.99']);
    }

    public function testSavesTheUnchangedRecord(): void
    {
        Livewire::test(OrderForm::class, ['record' => $this->order])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertStoredPrice(Money::EUR('19.99'), cents: 1999);
    }

    public function testSavesTheAmountInTheSelectedCurrency(): void
    {
        Livewire::test(OrderForm::class, ['record' => $this->order])
            ->fillForm(['currency' => 'BHD', 'price' => '7.255'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertStoredPrice(Money::BHD('7.255'), cents: 7255);
    }

    public function testFailsForTheAmountInAnotherCurrency(): void
    {
        // the unchanged amount is validated in the newly selected currency
        $test = Livewire::test(OrderForm::class, ['record' => $this->order])
            ->fillForm(['currency' => 'JPY'])
            ->call('save')
            ->assertHasFormErrors(['price']);

        $this->assertSame(['The price field must be a whole number in JPY.'], $test->errors()->get('data.price'));
        $this->assertStoredPrice(Money::EUR('19.99'), cents: 1999);
    }

    public function testSavesAnEmptyAmountAsNull(): void
    {
        Livewire::test(OrderForm::class, ['record' => $this->order])
            ->fillForm(['price' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $order = $this->order->fresh();
        $this->assertNotNull($order);
        $this->assertNull($order->price);
    }

    private function assertStoredPrice(Money $price, int $cents): void
    {
        $order = $this->order->fresh();

        $this->assertNotNull($order);
        $this->assertEquals($price, $order->price);
        $this->assertSame($cents, $order->getRawOriginal('price'));
    }
}
