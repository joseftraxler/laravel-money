<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use JosefTraxler\LaravelMoney\Money;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Application\Filament\Components\MoneyStateProductForm;
use Tests\Application\Filament\Components\ProductForm;
use Tests\Application\Filament\Models\Product;

/**
 * Forms of a record with money casts with a fixed currency, see docs/integrations/filament.md,
 * "Forms of models with a money cast" and "Validation".
 */
final class MoneyCastFormTest extends FilamentTestCase
{
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->decimal('price', 10, 2);
            $table->integer('fee');
            $table->decimal('total', 10, 2);
            $table->timestamps();
        });

        $this->product = Product::create([
            'price' => Money::EUR('19.99'),
            'fee' => Money::EUR('1.50'),
            'total' => Money::EUR('21.49'),
        ]);
    }

    public function testFillsTheFieldsWithTheDecimalsOfTheRecord(): void
    {
        // numeric() casts the state of the field to a float
        Livewire::test(ProductForm::class, ['record' => $this->product])
            ->assertFormSet(['price' => '19.99', 'fee' => '1.50', 'total' => 21.49]);
    }

    public function testSavesTheUnchangedRecord(): void
    {
        Livewire::test(ProductForm::class, ['record' => $this->product])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertStoredAmounts(price: '19.99', fee: 150, total: '21.49');
    }

    public function testSavesAnEditedRecord(): void
    {
        Livewire::test(ProductForm::class, ['record' => $this->product])
            ->fillForm(['price' => '25.5', 'fee' => '2', 'total' => '27.5'])
            ->call('save')
            ->assertHasNoFormErrors();

        // the fee is money created from the decimal, not the number read by the cast as cents
        $this->assertStoredAmounts(price: '25.50', fee: 200, total: '27.50');
    }

    public function testSavesAnInputOfTheBrowser(): void
    {
        Livewire::test(ProductForm::class, ['record' => $this->product])
            ->set('data.price', '25.5')
            ->set('data.fee', '2')
            ->set('data.total', '27.5')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertStoredAmounts(price: '25.50', fee: 200, total: '27.50');
    }

    #[DataProvider('dataFailsForAnInvalidAmountProvider')]
    public function testFailsForAnInvalidAmount(string $field, string $input, string $error): void
    {
        $test = Livewire::test(ProductForm::class, ['record' => $this->product])
            ->fillForm([$field => $input])
            ->call('save')
            ->assertHasFormErrors([$field]);

        $this->assertSame([$error], $test->errors()->get('data.' . $field));
        $this->assertStoredAmounts(price: '19.99', fee: 150, total: '21.49');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function dataFailsForAnInvalidAmountProvider(): iterable
    {
        yield 'amount not greater than the bound' => ['price', '0', 'The price field must be greater than €0.00.'];
        yield 'amount greater than the maximum' => ['price', '10000.01', 'The price field must not be greater than €10,000.00.'];
        yield 'more decimal places' => ['price', '7.255', 'The price field must have at most 2 decimal places in EUR.'];
        yield 'not a number' => ['price', 'abc', 'The price field must be a number.'];
        yield 'amount in cents not greater than the bound' => ['fee', '0', 'The fee field must be greater than €0.00.'];
        yield 'amount in cents greater than the maximum' => ['fee', '10000.01', 'The fee field must not be greater than €10,000.00.'];
        yield 'amount in cents with more decimal places' => ['fee', '1.505', 'The fee field must have at most 2 decimal places in EUR.'];
        yield 'decimal not greater than the bound' => ['total', '0', 'The total field must be greater than €0.00.'];
        yield 'decimal greater than the maximum' => ['total', '10000.01', 'The total field must not be greater than €10,000.00.'];
        yield 'decimal with more decimal places' => ['total', '1.505', 'The total field must have at most 2 decimal places in EUR.'];
        // the same message of the rules numeric and money is reported once
        yield 'decimal not a number' => ['total', 'abc', 'The total field must be a number.'];
    }

    public function testSavesUnchangedMoneyInTheStateOfATextInput(): void
    {
        // money is Stringable, so Filament 5.12.5+ accepts it in a text input and the money rule validates it
        Livewire::test(MoneyStateProductForm::class, ['record' => $this->product])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertStoredAmounts(price: '19.99', fee: 150, total: '21.49');
    }

    public function testThrowsForMoneyInTheStateOfANumericTextInput(): void
    {
        // the state is cast to a float when the form is filled
        $this->expectException(\ErrorException::class);
        $this->expectExceptionMessage('Object of class JosefTraxler\\LaravelMoney\\Money could not be converted to float');

        Livewire::test(MoneyStateProductForm::class, ['record' => $this->product, 'numeric' => true]);
    }

    /**
     * Asserts the amounts of the record in the database, the decimals by the cast (SQLite stores a decimal column
     * as a float) and the fee by its cents.
     */
    private function assertStoredAmounts(string $price, int $fee, string $total): void
    {
        $product = $this->product->fresh();

        $this->assertNotNull($product);
        $this->assertEquals(Money::EUR($price), $product->price);
        $this->assertSame($fee, $product->getRawOriginal('fee'));
        $this->assertEquals(Money::EUR($total), $product->total);
    }
}
