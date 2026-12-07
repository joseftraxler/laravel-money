<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\UnsupportedQueryException;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleInvoiceModel;
use Tests\TestCase;

final class MoneyBuilderMacrosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // SQLite in memory, which stores a decimal column as a float
        $capsule = new Capsule();
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $capsule->bootEloquent();
        $capsule->getConnection()->getSchemaBuilder()->create('invoices', static function (Blueprint $table): void {
            $table->id();
            $table->decimal('price', total: 10, places: 2)->nullable();
            $table->integer('fee')->nullable();
            $table->decimal('total', total: 10, places: 2)->nullable();
            $table->decimal('paid', total: 10, places: 2)->nullable();
            $table->integer('paid_in_cents')->nullable();
            $table->string('currency', length: 3)->nullable();
            $table->string('note')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Model::unsetConnectionResolver();

        parent::tearDown();
    }

    #[TestWith(['sumMoney', '19.51'])]
    #[TestWith(['minMoney', '2.50'])]
    #[TestWith(['maxMoney', '10.00'])]
    #[TestWith(['avgMoney', '6.50'])]
    public function testAggregatesAColumnWithAFixedCurrency(string $macro, string $expected): void
    {
        self::insert(['price' => '10.00'], ['price' => '2.50'], ['price' => null], ['price' => '7.01']);

        $money = TestExampleInvoiceModel::query()->{$macro}('price');

        $this->assertInstanceOf(Money::class, $money);
        $this->assertSame($expected, $money->getDecimal());
        $this->assertSame(Currency::of('EUR'), $money->getCurrency());
    }

    #[TestWith(['sumMoney', '0.30'])]
    #[TestWith(['avgMoney', '0.15'])]
    public function testRoundsAFloatOfTheDatabaseToThePrecision(string $macro, string $expected): void
    {
        // SQLite sums the floats to 0.30000000000000004
        self::insert(['price' => 0.1], ['price' => 0.2]);

        $this->assertSame($expected, TestExampleInvoiceModel::query()->{$macro}('price')?->getDecimal());
    }

    public function testRoundsTheAverageHalfUpToMinorUnits(): void
    {
        self::insert(['price' => '0.01'], ['price' => '0.02']);

        $this->assertSame('0.02', TestExampleInvoiceModel::query()->avgMoney('price')?->getDecimal());
    }

    #[TestWith(['sumMoney', '13.01'])]
    #[TestWith(['minMoney', '0.01'])]
    #[TestWith(['maxMoney', '10.50'])]
    #[TestWith(['avgMoney', '4.34'])]
    public function testReadsTheAggregateOfACastInCentsAsCents(string $macro, string $expected): void
    {
        self::insert(['fee' => 1050], ['fee' => 1], ['fee' => 250]);

        $money = TestExampleInvoiceModel::query()->{$macro}('fee');

        $this->assertSame($expected, $money?->getDecimal());
        $this->assertSame(Currency::of('USD'), $money->getCurrency());
    }

    public function testUsesTheDefaultCurrencyOfTheCast(): void
    {
        self::insert(['total' => '1.50'], ['total' => '2.00']);

        $this->app->make('config')->set('money.default_currency', 'GBP');
        try {
            $money = TestExampleInvoiceModel::query()->sumMoney('total');
        } finally {
            $this->app->make('config')->set('money.default_currency', null);
        }

        $this->assertSame('3.50', $money?->getDecimal());
        $this->assertSame(Currency::of('GBP'), $money->getCurrency());
    }

    #[TestWith(['sumMoney', 'paid', '12.50'])]
    #[TestWith(['minMoney', 'paid', '2.50'])]
    #[TestWith(['maxMoney', 'paid', '10.00'])]
    #[TestWith(['avgMoney', 'paid', '6.25'])]
    #[TestWith(['sumMoney', 'paid_in_cents', '12.50'])]
    #[TestWith(['avgMoney', 'paid_in_cents', '6.25'])]
    public function testAggregatesAColumnWithACurrencyColumn(string $macro, string $column, string $expected): void
    {
        // the rows without a currency are not read as money by the cast, so they are skipped
        self::insert(
            ['paid' => '10.00', 'paid_in_cents' => 1000, 'currency' => 'CZK'],
            ['paid' => null, 'paid_in_cents' => null, 'currency' => 'EUR'],
            ['paid' => '7.00', 'paid_in_cents' => 700, 'currency' => null],
            ['paid' => '9.00', 'paid_in_cents' => 900, 'currency' => ''],
            ['paid' => '2.50', 'paid_in_cents' => 250, 'currency' => 'CZK'],
        );

        $money = TestExampleInvoiceModel::query()->{$macro}($column);

        $this->assertSame($expected, $money?->getDecimal());
        $this->assertSame(Currency::of('CZK'), $money->getCurrency());
    }

    public function testComparesTheCurrenciesAsReadByTheCast(): void
    {
        self::insert(['paid' => '1.00', 'currency' => 'eur'], ['paid' => '2.00', 'currency' => 'EUR']);

        $money = TestExampleInvoiceModel::query()->sumMoney('paid');

        $this->assertSame('3.00', $money?->getDecimal());
        $this->assertSame(Currency::of('EUR'), $money->getCurrency());
    }

    #[TestWith(['sumMoney', '7.00'])]
    #[TestWith(['minMoney', '1.00'])]
    #[TestWith(['maxMoney', '4.00'])]
    #[TestWith(['avgMoney', '2.33'])]
    public function testMergesTheGroupsOfTheSameCurrency(string $macro, string $expected): void
    {
        self::insert(['paid' => '4.00', 'currency' => 'eur'], ['paid' => '1.00', 'currency' => 'EUR'], ['paid' => '2.00', 'currency' => 'eur']);

        $money = TestExampleInvoiceModel::query()->{$macro}('paid');

        $this->assertSame($expected, $money?->getDecimal());
        $this->assertSame(Currency::of('EUR'), $money->getCurrency());
    }

    #[TestWith(['sumMoney'])]
    #[TestWith(['minMoney'])]
    #[TestWith(['maxMoney'])]
    #[TestWith(['avgMoney'])]
    public function testThrowsForAnotherCurrencyAmongCurrenciesInDifferentCase(string $macro): void
    {
        // the lowest and the highest currency ("EUR" and "eur") are the same currency for the cast
        self::insert(['paid' => '1.00', 'currency' => 'EUR'], ['paid' => '2.00', 'currency' => 'USD'], ['paid' => '3.00', 'currency' => 'eur']);

        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "EUR", "USD" given.');

        TestExampleInvoiceModel::query()->{$macro}('paid');
    }

    #[TestWith(['sumMoney'])]
    #[TestWith(['minMoney'])]
    #[TestWith(['maxMoney'])]
    #[TestWith(['avgMoney'])]
    public function testThrowsForAColumnInDifferentCurrencies(string $macro): void
    {
        self::insert(['paid' => '1.00', 'currency' => 'USD'], ['paid' => '2.00', 'currency' => 'EUR'], ['paid' => null, 'currency' => 'CZK']);

        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage('Money must be currency of "EUR", "USD" given.');

        TestExampleInvoiceModel::query()->{$macro}('paid', default: 'EUR');
    }

    public function testAggregatesOnlyTheRowsOfTheQuery(): void
    {
        self::insert(
            ['price' => '1.00', 'paid' => '1.00', 'currency' => 'EUR', 'note' => 'a'],
            ['price' => '2.00', 'paid' => '2.00', 'currency' => 'USD', 'note' => 'b'],
            ['price' => '4.00', 'paid' => null, 'currency' => 'EUR', 'note' => 'a'],
        );

        $query = TestExampleInvoiceModel::query()->where('note', 'a');

        $this->assertSame('5.00', $query->sumMoney('price')?->getDecimal());
        $this->assertSame('1.00', $query->sumMoney('paid')?->getDecimal());
        $this->assertSame('3.00', TestExampleInvoiceModel::query()->paid()->sumMoney('price')?->getDecimal());
        // the conditions of a currency column are not added to the query of the builder
        $this->assertSame(['a', 'a'], $query->pluck('note')->all());
    }

    public function testReadsTheAggregateOfADriverReturningUpperCaseKeys(): void
    {
        self::insert(['price' => '1.00', 'paid' => '1.00', 'currency' => 'EUR'], ['price' => '2.00', 'paid' => '2.00', 'currency' => 'EUR']);

        TestExampleInvoiceModel::query()->getConnection()->getPdo()->setAttribute(\PDO::ATTR_CASE, \PDO::CASE_UPPER);

        $this->assertSame('1.50', TestExampleInvoiceModel::query()->avgMoney('price')?->getDecimal());
        $this->assertSame('3.00', TestExampleInvoiceModel::query()->sumMoney('paid')?->getDecimal());
    }

    public function testIgnoresTheOrderAndTheColumnsOfTheQuery(): void
    {
        self::insert(
            ['price' => '1.00', 'paid' => '1.00', 'currency' => 'EUR', 'note' => 'a'],
            ['price' => '2.00', 'paid' => '2.00', 'currency' => 'EUR', 'note' => 'a'],
            ['price' => '4.00', 'paid' => '4.00', 'currency' => 'EUR', 'note' => 'b'],
        );

        // the bindings of the columns and the order are removed with them, so they are not bound to the conditions;
        // the order by the selected label would fail without the label
        $query = TestExampleInvoiceModel::query()
            ->select('note')
            ->selectRaw('? as label', ['b'])
            ->where('note', 'a')
            ->orderByRaw('label = ?', ['c'])
            ->orderByDesc('id');

        $this->assertSame('3.00', $query->sumMoney('price')?->getDecimal());
        $this->assertSame('1.50', $query->avgMoney('paid')?->getDecimal());
    }

    #[DataProvider('dataThrowsForAQueryThatIsNotAggregableProvider')]
    public function testThrowsForAQueryThatIsNotAggregable(\Closure $query, string $column): void
    {
        self::insert(['price' => '1.00', 'paid' => '1.00', 'currency' => 'EUR', 'note' => 'a']);

        $this->expectException(UnsupportedQueryException::class);
        $this->expectExceptionMessage('Money of a query with groupBy(), having(), union(), distinct(), limit() or offset() cannot be aggregated by avgMoney(), aggregate the collection of the results instead.');

        $query(TestExampleInvoiceModel::query())->avgMoney($column);
    }

    /**
     * @return iterable<string, array{\Closure(Builder<TestExampleInvoiceModel>): Builder<TestExampleInvoiceModel>, string}>
     */
    public static function dataThrowsForAQueryThatIsNotAggregableProvider(): iterable
    {
        yield 'groupBy' => [static fn (Builder $query): Builder => $query->groupBy('note'), 'price'];
        yield 'having' => [static fn (Builder $query): Builder => $query->having('note', '=', 'a'), 'paid'];
        yield 'union' => [static fn (Builder $query): Builder => $query->union(TestExampleInvoiceModel::query()->toBase()), 'price'];
        // SQL would give "select distinct sum(…)", not the sum of the distinct amounts
        yield 'distinct' => [static fn (Builder $query): Builder => $query->distinct(), 'price'];
        yield 'distinct columns' => [static fn (Builder $query): Builder => $query->distinct('price'), 'paid'];
        // SQL would limit the single row of the aggregate, not the amounts
        yield 'limit' => [static fn (Builder $query): Builder => $query->latest('id')->limit(1), 'price'];
        yield 'offset' => [static fn (Builder $query): Builder => $query->offset(1), 'paid'];
    }

    #[DataProvider('dataReturnsNullOrTheDefaultForNoMoneyProvider')]
    public function testReturnsNullOrTheDefaultForNoMoney(string $macro, string $column, string $currency): void
    {
        self::insert(['note' => 'no money'], ['paid' => '1.00', 'paid_in_cents' => 100, 'currency' => null]);

        $query = TestExampleInvoiceModel::query();
        $default = Money::fromDecimal('1', $currency);

        $this->assertNull($query->{$macro}($column));
        $this->assertNull($query->{$macro}($column, default: null));
        $this->assertSame('0.00', $query->{$macro}($column, default: $currency)?->getDecimal());
        $this->assertSame(Currency::of($currency), $query->{$macro}($column, default: $currency)?->getCurrency());
        $this->assertSame(Currency::of($currency), $query->{$macro}($column, default: Currency::of($currency))?->getCurrency());
        $this->assertSame($default, $query->{$macro}($column, default: $default));
        $this->assertNull(TestExampleInvoiceModel::query()->where('note', 'none')->{$macro}($column));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function dataReturnsNullOrTheDefaultForNoMoneyProvider(): iterable
    {
        // the default of a fixed currency is in the currency of the cast, of a currency column in any currency
        foreach (['sumMoney', 'minMoney', 'maxMoney', 'avgMoney'] as $macro) {
            foreach (['price' => 'EUR', 'fee' => 'USD', 'paid' => 'CZK', 'paid_in_cents' => 'GBP'] as $column => $currency) {
                yield "{$macro} of {$column}" => [$macro, $column, $currency];
            }
        }
    }

    public function testReturnsTheAggregateRatherThanTheDefault(): void
    {
        self::insert(['price' => '0.00', 'paid' => '0.00', 'currency' => 'EUR']);

        $this->assertSame('0.00', TestExampleInvoiceModel::query()->sumMoney('price', default: Money::EUR('5.00'))?->getDecimal());
        $this->assertSame(Currency::of('EUR'), TestExampleInvoiceModel::query()->sumMoney('paid', default: 'CZK')?->getCurrency());
    }

    #[TestWith(['price', 'USD', 'Money must be currency of "EUR", "USD" given.'])]
    #[TestWith(['fee', 'EUR', 'Money must be currency of "USD", "EUR" given.'])]
    public function testThrowsForADefaultInAnotherCurrencyThanTheFixedCurrencyOfTheCast(string $column, string $default, string $message): void
    {
        // also when there is money to aggregate, so that a wrong default is found
        self::insert(['price' => '1.00', 'fee' => 100]);

        $this->expectException(MoneyMismatchCurrencyException::class);
        $this->expectExceptionMessage($message);

        TestExampleInvoiceModel::query()->sumMoney($column, default: $default);
    }

    #[TestWith(['CZ'])]
    #[TestWith([''])]
    public function testThrowsForAnInvalidCurrencyOfTheDefault(string $default): void
    {
        self::insert(['price' => '1.00']);

        $this->expectException(InvalidCurrencyException::class);

        TestExampleInvoiceModel::query()->sumMoney('price', default: $default);
    }

    #[TestWith(['note'])]
    #[TestWith(['id'])]
    #[TestWith(['missing'])]
    public function testThrowsForAColumnWithoutMoneyCast(string $column): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage(sprintf('Attribute "%s" of model %s has no money cast.', $column, TestExampleInvoiceModel::class));

        TestExampleInvoiceModel::query()->sumMoney($column);
    }

    public function testIsRegisteredOnTheEloquentBuilder(): void
    {
        $this->assertTrue(Builder::hasGlobalMacro('sumMoney'));
        $this->assertTrue(Builder::hasGlobalMacro('minMoney'));
        $this->assertTrue(Builder::hasGlobalMacro('maxMoney'));
        $this->assertTrue(Builder::hasGlobalMacro('avgMoney'));
    }

    /**
     * @param array<string, mixed> ...$rows
     */
    private static function insert(array ...$rows): void
    {
        foreach ($rows as $row) {
            TestExampleInvoiceModel::query()->insert($row);
        }
    }
}
