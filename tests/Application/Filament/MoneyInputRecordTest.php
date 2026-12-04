<?php

declare(strict_types=1);

namespace Tests\Application\Filament;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\ViewException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Integrations\Filament\MoneyInput;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Application\Filament\Models\Category;
use Tests\Application\Filament\Models\Fee;
use Tests\Application\Filament\Models\Invoice;
use Tests\Application\Filament\Models\Order;
use Tests\Application\Filament\Models\Product;

/**
 * Forms of records with money casts with MoneyInput, filled and saved as by EditRecord of Filament, see
 * docs/integrations/filament.md, "MoneyInput".
 */
final class MoneyInputRecordTest extends MoneyInputTestCase
{
    private Product $product;

    private Order $order;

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
        Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            $table->integer('price')->nullable();
            $table->string('currency');
            $table->timestamps();
        });

        $this->product = Product::create([
            'price' => Money::EUR('1234.56'),
            'fee' => Money::EUR('1.50'),
            'total' => Money::EUR('1236.06'),
        ]);
        $this->order = Order::create(['price' => Money::BHD('1234.567')]);
    }

    public function testReadsTheDecimalOfACastSerializedToTheDecimalInAnyLocale(): void
    {
        App::setLocale('de_DE');
        $fee = $this->createFee();

        // the decimal "1.500" would be 1500 BHD as an input in de
        $test = self::form(static fn (): array => [MoneyInput::make('amount')], $fee)
            ->assertSet('data.amount', '1,500')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(['amount' => Money::BHD('1.5')], $test->get('saved'));
        $this->assertEquals(Money::BHD('1.5'), $fee->fresh()?->amount);
    }

    public function testKeepsTheInputEqualToTheDecimalOfTheRecord(): void
    {
        App::setLocale('de_DE');
        $fee = $this->createFee();

        // only the decimal of the record filled to the form is the money, an input is read in the locale
        self::form(static fn (): array => [MoneyInput::make('amount')], $fee)
            ->set('data.amount', '1.500')
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSet('data.amount', '1.500');

        $this->assertEquals(Money::BHD('1500'), $fee->fresh()?->amount);
    }

    public function testKeepsTheInputPreservedForAnotherRecord(): void
    {
        App::setLocale('de_DE');

        $test = self::form(static fn (): array => [MoneyInput::make('amount')], $this->createFee())
            ->set('data.amount', '1.500')
            ->call('createAnother', ['amount'])
            ->assertSet('data.amount', '1.500');

        $this->assertEquals(Money::BHD('1500'), $test->instance()->form->getState()['amount']);
    }

    public function testEditsMoneyInItemsOfARepeaterStoredInAnArray(): void
    {
        // the items take the default currency, not the currency of the money cast of the record of the same name
        Config::set('money.default_currency', 'CZK');
        $invoice = $this->createInvoice(['price' => Money::EUR('10'), 'items' => []]);

        self::invoiceForm($invoice)
            ->fillForm(['items' => ['a' => ['price' => '12.50']]])
            ->call('save')
            ->assertHasNoFormErrors();

        $stored = $invoice->fresh();
        $this->assertNotNull($stored);
        $this->assertSame([['price' => ['decimal' => '12.50', 'currency' => 'CZK']]], $stored->items);

        // the money serialized by jsonSerialize() is shown, saved unchanged and edited
        $test = self::invoiceForm($stored);
        $key = array_key_first((array) $test->get('data.items'));
        $test->assertSet("data.items.$key.price", '12.50')
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame([['price' => ['decimal' => '12.50', 'currency' => 'CZK']]], $invoice->fresh()?->items);

        $test->set("data.items.$key.price", '1,234.5')
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame([['price' => ['decimal' => '1234.50', 'currency' => 'CZK']]], $invoice->fresh()?->items);
    }

    public function testReadsMoneySerializedWithTheKeysInAnyOrder(): void
    {
        $invoice = $this->createInvoice([
            'price' => Money::EUR('10'),
            'items' => [['price' => ['currency' => 'CZK', 'decimal' => '12.50']]],
        ]);

        $test = self::invoiceForm($invoice);
        $key = array_key_first((array) $test->get('data.items'));

        $test->assertSet("data.items.$key.price", '12.50');
    }

    /**
     * @param array<string, mixed> $serialized
     */
    #[DataProvider('dataFailsForInvalidSerializedMoneyProvider')]
    public function testFailsForInvalidSerializedMoney(array $serialized): void
    {
        // the record is opened, the invalid money is reported by the validation
        $invoice = $this->createInvoice(['price' => Money::EUR('10'), 'items' => [['price' => $serialized]]]);

        $test = self::invoiceForm($invoice);
        $key = array_key_first((array) $test->get('data.items'));

        $test->assertSet("data.items.$key.price", $serialized)
            ->call('save')
            ->assertHasFormErrors(["items.$key.price"]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function dataFailsForInvalidSerializedMoneyProvider(): iterable
    {
        yield 'decimal as a number' => [['decimal' => 12.5, 'currency' => 'CZK']];
        yield 'more decimal places than the currency has' => [['decimal' => '12.505', 'currency' => 'CZK']];
        yield 'invalid decimal' => [['decimal' => '12,50', 'currency' => 'CZK']];
        yield 'invalid currency' => [['decimal' => '12.50', 'currency' => 'not a currency']];
        yield 'empty currency' => [['decimal' => '12.50', 'currency' => '']];
        yield 'another key' => [['decimal' => '12.50', 'currency' => 'CZK', 'note' => '']];
    }

    public function testTakesTheCurrencyOfTheCastForANewItemOfARepeaterWithARelationshipToTheSameModel(): void
    {
        // the new item is of the model Category given only by its class, as the record is, but is its own model
        Config::set('money.default_currency', 'CZK');
        Schema::create('categories', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->timestamps();
        });
        $category = Category::create(['price' => Money::EUR('10')]);

        self::form(static fn (): array => [
            Repeater::make('children')->relationship()->schema([MoneyInput::make('price')])->defaultItems(0),
        ], $category)
            ->fillForm(['children' => ['a' => ['price' => '1,234.56']]])
            ->assertSeeHtml('€')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(Money::EUR('1234.56'), $category->children()->sole()->price);
    }

    public function testDoesNotTakeTheMoneyOfTheRecordForAnItemOfARepeaterStoredInAnArray(): void
    {
        // the decimal of an item equal to the decimal of the money of the record of the same name stays the input
        $invoice = $this->createInvoice(['price' => Money::EUR('10'), 'items' => [['price' => '10.00']]]);

        $test = self::form(static fn (): array => [
            Repeater::make('items')->schema([MoneyInput::make('price')->currency('CZK')]),
        ], $invoice);
        $key = array_key_first((array) $test->get('data.items'));

        $test->assertSet("data.items.$key.price", '10.00')
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame([['price' => ['decimal' => '10.00', 'currency' => 'CZK']]], $invoice->fresh()?->items);
    }

    public function testThrowsForMoneyOfTheRecordInAnotherCurrencyThanTheField(): void
    {
        try {
            self::form(static fn (): array => [MoneyInput::make('price')->currency('EUR')], $this->order);
            $this->fail('The money in BHD is filled to a field in EUR.');
        } catch (ViewException $exception) {
            // the money would be saved in the currency of the field; the form is filled when the component is rendered
            $this->assertInstanceOf(MoneyMismatchCurrencyException::class, $exception->getPrevious());
            $this->assertSame('Money must be currency of "EUR", "BHD" given.', $exception->getPrevious()->getMessage());
        }
    }

    public function testShowsTheMoneyOfTheRecordInTheLocale(): void
    {
        App::setLocale('cs');

        // the decimal of a cast serialized to the decimal is shown as money
        self::productForm()
            ->assertSet('data.price', "1\u{00A0}234,56")
            ->assertSet('data.fee', '1,50')
            ->assertSet('data.total', "1\u{00A0}236,06")
            ->assertFormSet(['price' => Money::EUR('1234.56'), 'fee' => Money::EUR('1.50'), 'total' => Money::EUR('1236.06')]);
    }

    public function testSavesTheUnchangedRecord(): void
    {
        App::setLocale('cs');

        self::productForm()
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertStoredProduct(price: '1234.56', fee: 150, total: '1236.06');
    }

    public function testSavesAnEditedRecord(): void
    {
        App::setLocale('cs');

        self::productForm()
            ->set('data.price', '2 345,6')
            ->set('data.fee', '2')
            ->set('data.total', "2\u{00A0}347,60")
            ->call('save')
            ->assertHasNoFormErrors();

        // the fee is money created from the input, not the number read by the cast as cents
        $this->assertStoredProduct(price: '2345.60', fee: 200, total: '2347.60');
    }

    public function testDoesNotSaveAnInvalidRecord(): void
    {
        App::setLocale('cs');

        $test = self::productForm()
            ->set('data.price', '0')
            ->set('data.fee', '1,505')
            ->call('save')
            ->assertHasFormErrors(['price', 'fee']);

        $this->assertSame(['Pole price musí být větší než 0,00' . "\u{00A0}€."], $test->errors()->get('data.price'));
        $this->assertSame(['Pole fee může mít v EUR nejvýše 2 desetinná místa.'], $test->errors()->get('data.fee'));
        $this->assertStoredProduct(price: '1234.56', fee: 150, total: '1236.06');
    }

    public function testSavesTheUnchangedRecordWithACurrencyColumn(): void
    {
        $test = self::orderForm()
            ->assertSet('data.price', '1,234.567')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('BHD', $test->get('data.currency'));
        $this->assertStoredOrder(price: 1234567, currency: 'BHD');
    }

    public function testSavesTheRecordWithAnotherCurrency(): void
    {
        self::orderForm()
            ->set('data.currency', 'JPY')
            ->set('data.price', '1,500')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertStoredOrder(price: 1500, currency: 'JPY');
    }

    public function testValidatesTheUnchangedAmountInAnotherCurrency(): void
    {
        $test = self::orderForm()
            ->set('data.currency', 'JPY')
            ->call('save')
            ->assertHasFormErrors(['price']);

        $this->assertSame(['The price field must be a whole number in JPY.'], $test->errors()->get('data.price'));
        $this->assertStoredOrder(price: 1234567, currency: 'BHD');
    }

    public function testSavesTheRecordInItsCurrencyWithoutTheFieldOfTheCurrencyColumn(): void
    {
        self::form(static fn (): array => [MoneyInput::make('price')->greaterThan(0)], $this->order)
            ->assertFormFieldExists('price', static fn (MoneyInput $field): bool => $field->getCurrency()?->getCode() === 'BHD')
            ->set('data.price', '7.255')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertStoredOrder(price: 7255, currency: 'BHD');
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createInvoice(array $attributes): Invoice
    {
        Schema::create('invoices', static function (Blueprint $table): void {
            $table->id();
            $table->decimal('price', 10, 2);
            $table->text('items');
            $table->timestamps();
        });

        return Invoice::create($attributes);
    }

    private static function invoiceForm(Invoice $invoice): \Livewire\Features\SupportTesting\Testable
    {
        return self::form(static fn (): array => [
            MoneyInput::make('price'),
            Repeater::make('items')->schema([MoneyInput::make('price')])->defaultItems(0),
        ], $invoice);
    }

    private function createFee(): Fee
    {
        Schema::create('fees', static function (Blueprint $table): void {
            $table->id();
            $table->string('amount');
            $table->timestamps();
        });

        return Fee::create(['amount' => Money::BHD('1.5')]);
    }

    private function productForm(): \Livewire\Features\SupportTesting\Testable
    {
        return self::form(static fn (): array => [
            MoneyInput::make('price')->required()->greaterThan(0)->maxValue(10000),
            MoneyInput::make('fee')->required(),
            MoneyInput::make('total')->required(),
        ], $this->product);
    }

    private function orderForm(): \Livewire\Features\SupportTesting\Testable
    {
        return self::form(static fn (): array => [
            Select::make('currency')
                ->options(['EUR' => 'Euro', 'JPY' => 'Japanese yen', 'BHD' => 'Bahraini dinar'])
                ->required(),
            MoneyInput::make('price')->required(),
        ], $this->order);
    }

    /**
     * Asserts the amounts of the product in the database, the decimals by the cast (SQLite stores a decimal column
     * as a float) and the fee by its cents.
     */
    private function assertStoredProduct(string $price, int $fee, string $total): void
    {
        $product = $this->product->fresh();

        $this->assertNotNull($product);
        $this->assertEquals(Money::EUR($price), $product->price);
        $this->assertSame($fee, $product->getRawOriginal('fee'));
        $this->assertEquals(Money::EUR($total), $product->total);
    }

    private function assertStoredOrder(int $price, string $currency): void
    {
        $order = $this->order->fresh();

        $this->assertNotNull($order);
        $this->assertSame($price, $order->getRawOriginal('price'));
        $this->assertSame($currency, $order->getRawOriginal('currency'));
    }
}
