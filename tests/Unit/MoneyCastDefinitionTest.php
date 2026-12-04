<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Database\Eloquent\Casts\AsArrayObject;
use Illuminate\Database\Eloquent\Model;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Support\MoneyCastDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Examples\TestExampleBuilderModel;
use Tests\Examples\TestExampleCurrencyEnum;
use Tests\Examples\TestExampleModel;
use Tests\Examples\TestExampleMoney;
use Tests\Examples\TestExampleMoneyCast;
use Tests\TestCase;

final class MoneyCastDefinitionTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->app->make('config')->set('money.default_currency', null);

        parent::tearDown();
    }

    #[DataProvider('dataReadsTheCurrencyOfTheCastProvider')]
    public function testReadsTheCurrencyOfTheCast(Model $model, string $attribute, ?string $currency, ?string $currencyColumn): void
    {
        $definition = MoneyCastDefinition::of($model, $attribute);

        $this->assertNotNull($definition);
        $this->assertSame($currency, $definition->currency instanceof TestExampleCurrencyEnum ? $definition->currency->value : $definition->currency);
        $this->assertSame($currencyColumn, $definition->currencyColumn);
    }

    /**
     * @return iterable<string, array{Model, string, string|null, string|null}>
     */
    public static function dataReadsTheCurrencyOfTheCastProvider(): iterable
    {
        yield 'fixed currency' => [new TestExampleModel(), 'price_eur', 'EUR', null];
        yield 'currency column' => [new TestExampleModel(), 'paid', null, 'paid_currency'];
        yield 'currency column in cents' => [new TestExampleModel(), 'paid_in_cents', null, 'paid_in_cents_currency'];
        yield 'fixed currency of AsMoney' => [new TestExampleBuilderModel(), 'price_eur', 'EUR', null];
        yield 'currency column of AsMoney' => [new TestExampleBuilderModel(), 'paid', null, 'paid_currency'];
        yield 'serialized to the decimal' => [new TestExampleBuilderModel(), 'fee', 'USD', null];
        yield 'class extending money' => [self::model(['price' => TestExampleMoney::class . ':CZK,cents']), 'price', 'CZK', null];
        yield 'Castable returning a money cast' => [self::model(['price' => TestExampleMoneyCast::class]), 'price', null, 'currency'];
        // the arguments are split as by the model, only the first colon separates them from the class
        yield 'currency column with a colon' => [self::model(['price' => Money::class . ':currency:code,cents']), 'price', null, 'currency:code'];
    }

    #[DataProvider('dataReadsTheDefaultCurrencyProvider')]
    public function testReadsTheDefaultCurrency(string $cast): void
    {
        $this->app->make('config')->set('money.default_currency', 'JPY');

        $definition = MoneyCastDefinition::of(self::model(['price' => $cast]), 'price');

        $this->assertEquals(new MoneyCastDefinition('JPY', currencyColumn: null), $definition);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dataReadsTheDefaultCurrencyProvider(): iterable
    {
        yield 'without arguments' => [Money::class];
        yield 'empty currency' => [Money::class . ':,cents'];
    }

    #[DataProvider('dataReadsNoDefinitionWithoutAMoneyCastProvider')]
    public function testReadsNoDefinitionWithoutAMoneyCast(Model $model, string $attribute): void
    {
        $this->assertNull(MoneyCastDefinition::of($model, $attribute));
    }

    /**
     * @return iterable<string, array{Model, string}>
     */
    public static function dataReadsNoDefinitionWithoutAMoneyCastProvider(): iterable
    {
        yield 'attribute without a cast' => [new TestExampleModel(), 'note'];
        yield 'cast of a scalar' => [new TestExampleModel(), 'paid_currency'];
        yield 'cast of an enum' => [new TestExampleModel(), 'paid_in_cents_currency'];
        yield 'cast with arguments' => [self::model(['price' => 'decimal:2']), 'price'];
        yield 'Castable of another cast' => [self::model(['price' => AsArrayObject::class]), 'price'];
    }

    public function testThrowsForAnInvalidMoneyCast(): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage('Money cast requires currency argument.');

        MoneyCastDefinition::of(self::model(['price' => Money::class . ':,cents']), 'price');
    }

    /**
     * @param array<string, string> $casts
     */
    private static function model(array $casts): Model
    {
        return new TestExampleModel()->mergeCasts($casts);
    }
}
