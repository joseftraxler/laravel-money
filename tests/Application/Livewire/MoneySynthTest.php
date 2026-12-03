<?php

declare(strict_types=1);

namespace Tests\Application\Livewire;

use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Integrations\Livewire\Exceptions\InvalidStateException;
use JosefTraxler\LaravelMoney\Integrations\Livewire\LivewireIntegrationServiceProvider;
use JosefTraxler\LaravelMoney\Integrations\Livewire\MoneySynth;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Providers\LaravelMoneyServiceProvider;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleComponents\Checksum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Application\Livewire\Components\FormComponent;
use Tests\Application\Livewire\Components\PriceComponent;
use Tests\Examples\TestExampleAbstractMoney;
use Tests\Examples\TestExampleMoney;
use Tests\TestCase;

/**
 * Runs in the test application built by bin/build-test-app, Tests\TestCase is the test case of the application,
 * which registers the package and Livewire by the package discovery.
 */
final class MoneySynthTest extends TestCase
{
    public function testRegistersTheIntegrationByThePackageDiscovery(): void
    {
        $this->assertNotEmpty($this->app->getProviders(LaravelMoneyServiceProvider::class));
        $this->assertNotEmpty($this->app->getProviders(LivewireIntegrationServiceProvider::class));
    }

    #[TestWith([MoneySynth::class])]
    #[TestWith([LivewireIntegrationServiceProvider::class])]
    public function testIntegrationClassIsInternal(string $class): void
    {
        $docComment = (string) (new \ReflectionClass($class))->getDocComment();

        $this->assertMatchesRegularExpression('~^\s*\*\s*@internal\b~m', $docComment);
    }

    public function testDehydratesMoneyToItsDecimalWithTheClassAndTheCurrency(): void
    {
        $test = Livewire::test(PriceComponent::class);

        $this->assertSame(
            ['19.99', ['class' => Money::class, 'currency' => 'EUR', 's' => MoneySynth::$key]],
            $test->snapshot['data']['price'],
        );
    }

    public function testKeepsMoneyOfACustomClass(): void
    {
        $test = Livewire::test(PriceComponent::class, ['price' => TestExampleMoney::fromDecimal('1500', 'JPY')])
            ->call('$refresh');

        $this->assertEquals(TestExampleMoney::fromDecimal('1500', 'JPY'), $test->get('price'));
    }

    public function testSubmitsUnchangedMoney(): void
    {
        $test = Livewire::test(PriceComponent::class)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(Money::EUR('19.99'), $test->get('price'));
        // the property is validated as money, so validate() returns it
        $this->assertEquals(Money::EUR('19.99'), $test->get('saved'));
    }

    public function testFailsForAPropertyInAnotherCurrencyThanTheRule(): void
    {
        $test = Livewire::test(PriceComponent::class, ['price' => Money::USD('19.99')])
            ->call('save');

        $this->assertSame(['The price field has an invalid currency.'], $test->errors()->get('price'));
        $this->assertNull($test->get('saved'));
    }

    #[TestWith(['7.25', '7.25'])]
    #[TestWith(['7.2', '7.20'])]
    #[TestWith([7, '7.00'])]
    #[TestWith([7.25, '7.25'])]
    public function testHydratesAValidEditToMoney(int|float|string $input, string $decimal): void
    {
        $test = Livewire::test(PriceComponent::class)
            ->set('price', $input)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(Money::EUR($decimal), $test->get('price'));
        $this->assertEquals(Money::EUR($decimal), $test->get('saved'));
    }

    #[DataProvider('dataKeepsAnInvalidEditForTheValidationProvider')]
    public function testKeepsAnInvalidEditForTheValidation(int|float|string $input, string $error): void
    {
        $test = Livewire::test(PriceComponent::class)
            ->set('price', $input)
            ->call('save');

        $this->assertSame([$error], $test->errors()->get('price'));
        // the property of the component is a string, so a float is converted by PHP
        $this->assertSame((string) $input, $test->get('price'));
        $this->assertNull($test->get('saved'));
    }

    /**
     * @return iterable<string, array{int|float|string, string}>
     */
    public static function dataKeepsAnInvalidEditForTheValidationProvider(): iterable
    {
        $twoPlaces = 'The price field must have at most 2 decimal places in EUR.';
        $notNumber = 'The price field must be a number.';

        yield 'more decimal places' => ['7.255', $twoPlaces];
        yield 'float with more decimal places' => [7.255, $twoPlaces];
        yield 'not a number' => ['abc', $notNumber];
        yield 'decimal comma' => ['7,25', $notNumber];
        yield 'exponent' => ['1e2', $notNumber];
    }

    public function testKeepsACorrectedEditAsTheInput(): void
    {
        // the invalid input has no meta, so the corrected one is not hydrated to money
        $test = Livewire::test(PriceComponent::class)
            ->set('price', 'abc')
            ->set('price', '7.25')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('7.25', $test->get('saved'));
    }

    public function testComparesAPropertyByTheMoneyRule(): void
    {
        $test = Livewire::test(PriceComponent::class)
            ->set('price', '100.01')
            ->call('save');

        $this->assertSame(['The price field must not be greater than €100.00.'], $test->errors()->get('price'));
        $this->assertEquals(Money::EUR('100.01'), $test->get('price'));
    }

    #[TestWith([''])]
    #[TestWith([null])]
    public function testHydratesAnEmptyEditToNull(?string $input): void
    {
        $test = Livewire::test(PriceComponent::class)
            ->set('price', $input)
            ->call('save')
            ->assertHasErrors(['price' => ['required']]);

        $this->assertNull($test->get('price'));
    }

    public function testValidatesNestedMoneyByTheMoneyRule(): void
    {
        $test = Livewire::test(FormComponent::class)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(Money::EUR('19.99'), $test->get('saved.price'));
    }

    public function testHydratesAValidNestedEditToMoney(): void
    {
        $test = Livewire::test(FormComponent::class)
            ->set('data.price', '7.25')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(Money::EUR('7.25'), $test->get('saved.price'));
    }

    /**
     * @param string|list<string> $input
     */
    #[TestWith(['7.255', 'The data.price field must have at most 2 decimal places in EUR.'])]
    #[TestWith(['abc', 'The data.price field must be a number.'])]
    #[TestWith([['7.25'], 'The data.price field must be a number.'])]
    public function testKeepsAnInvalidNestedEditForTheValidation(string|array $input, string $error): void
    {
        $test = Livewire::test(FormComponent::class)
            ->set('data.price', $input)
            ->call('save');

        $this->assertSame([$error], $test->errors()->get('data.price'));
        $this->assertSame($input, $test->get('data.price'));
    }

    #[TestWith(['100.01', 'The data.price field must be less than or equal to €100.00.'])]
    #[TestWith(['0', 'The data.price field must be greater than €0.00.'])]
    public function testComparesNestedMoneyByTheMoneyRule(string $input, string $error): void
    {
        $test = Livewire::test(FormComponent::class)
            ->set('data.price', $input)
            ->call('save');

        $this->assertSame([$error], $test->errors()->get('data.price'));
        $this->assertEquals(Money::EUR($input), $test->get('data.price'));
    }

    /**
     * @param array<string, mixed> $meta
     */
    #[DataProvider('dataThrowsForTamperedMetaProvider')]
    public function testThrowsForTamperedMeta(array $meta, string $message): void
    {
        $snapshot = self::withMeta(Livewire::test(PriceComponent::class)->snapshot, 'price', $meta);

        $this->expectException(InvalidStateException::class);
        $this->expectExceptionMessage($message);

        Livewire::update($snapshot, [], []);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function dataThrowsForTamperedMetaProvider(): iterable
    {
        $class = 'Livewire state of money must have a class implementing Money that is not abstract, %s given.';
        $currency = 'Livewire state of money must have a valid ISO 4217 currency code, %s given.';

        yield 'class that is not money' => [['class' => \ArrayObject::class], sprintf($class, '"ArrayObject"')];
        yield 'unknown class' => [['class' => 'App\Missing'], sprintf($class, '"App\Missing"')];
        yield 'abstract class' => [['class' => TestExampleAbstractMoney::class], sprintf($class, '"' . TestExampleAbstractMoney::class . '"')];
        yield 'interface' => [['class' => Contracts\Money::class], sprintf($class, '"' . Contracts\Money::class . '"')];
        yield 'missing class' => [['class' => null], sprintf($class, 'null')];
        yield 'invalid currency' => [['currency' => 'EURO'], sprintf($currency, '"EURO"')];
        yield 'lowercase currency' => [['currency' => 'eur'], sprintf($currency, '"eur"')];
        yield 'missing currency' => [['currency' => null], sprintf($currency, 'null')];
    }

    /**
     * The snapshot with the meta of the property changed (null removes a key) and a valid checksum, as if the key
     * of the application leaked.
     *
     * @param array{data: array<string, mixed>, checksum: string} $snapshot
     * @param array<string, mixed> $meta
     * @return array{data: array<string, mixed>, checksum: string}
     */
    private static function withMeta(array $snapshot, string $property, array $meta): array
    {
        /** @var array{mixed, array<string, mixed>} $tuple */
        $tuple = $snapshot['data'][$property];
        $tuple[1] = array_filter([...$tuple[1], ...$meta], static fn (mixed $value): bool => $value !== null);
        $snapshot['data'][$property] = $tuple;
        unset($snapshot['checksum']);
        $snapshot['checksum'] = Checksum::generate($snapshot);

        return $snapshot;
    }
}
