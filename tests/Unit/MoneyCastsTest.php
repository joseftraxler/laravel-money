<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use JosefTraxler\LaravelMoney\Builders\MoneyCastBuilder;
use JosefTraxler\LaravelMoney\Casts\AsMoney;
use JosefTraxler\LaravelMoney\Casts\DecimalSerializedMoneyCast;
use JosefTraxler\LaravelMoney\Casts\MoneyCast;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleBuilderModel;
use Tests\Examples\TestExampleCurrencyEnum;
use Tests\Examples\TestExampleModel;
use Tests\Examples\TestExampleMoneyCast;
use Tests\TestCase;

final class MoneyCastsTest extends TestCase
{
    public function testCastsMoneyWithFixedCurrencyToModelAttribute(): void
    {
        $model = new TestExampleModel(['price_eur' => '1.00']);

        $this->assertInstanceOf(Money::class, $model->price_eur);
        $this->assertSame('1.00', $model->price_eur->getDecimal());
        $this->assertSame(Currency::of('EUR'), $model->price_eur->getCurrency());
    }

    public function testCastsMoneyWithCurrencyColumnToModelAttribute(): void
    {
        $model = self::fromDatabase(['paid' => '1.00', 'paid_currency' => 'USD']);

        $this->assertInstanceOf(Money::class, $model->paid);
        $this->assertSame('1.00', $model->paid->getDecimal());
        $this->assertSame(Currency::of('USD'), $model->paid->getCurrency());
    }

    public function testSetsMoneyAttribute(): void
    {
        $model = new TestExampleModel(['price_eur' => '1.00']);

        $model->price_eur = new Money(2, Currency::of('EUR'));

        $this->assertSame('2.00', $model->price_eur->getDecimal());
    }

    public function testSetsCurrencyAttributeWhenMoneyChanges(): void
    {
        $model = self::fromDatabase(['paid' => '1.00', 'paid_currency' => 'USD']);

        $model->paid = new Money(2, Currency::of('EUR'));

        $this->assertSame('EUR', $model->paid->getCurrency()->getCode());
    }

    public function testCastsNullMoneyWithFixedCurrency(): void
    {
        $model = new TestExampleModel(['price_eur' => null]);

        $this->assertNull($model->price_eur);
    }

    public function testCastsNullMoneyWithDynamicCurrency(): void
    {
        $model = new TestExampleModel(['paid' => null, 'paid_currency' => 'USD']);

        $this->assertNull($model->paid);
    }

    public function testCastsMoneyInCents(): void
    {
        $money = self::fromDatabase([
            'paid_in_cents' => 150,
            'paid_in_cents_currency' => TestExampleCurrencyEnum::USD->value,
        ])->paid_in_cents;

        $this->assertInstanceOf(Money::class, $money);
        $this->assertSame('1.50', $money->getDecimal());
        $this->assertSame('150', $money->getCents());
        $this->assertSame(Currency::of(TestExampleCurrencyEnum::USD), $money->getCurrency());
    }

    public function testCastsCentsBeyondTheIntRangeFromTheDatabase(): void
    {
        $money = self::fromDatabase([
            'paid_in_cents' => '100000000000000000000',
            'paid_in_cents_currency' => TestExampleCurrencyEnum::USD->value,
        ])->paid_in_cents;

        $this->assertSame('1000000000000000000.00', $money->getDecimal());
    }

    // e.g. MySQL returns a DECIMAL(10,2) column as a string with decimal places, cents belong in an integer column
    #[TestWith(['150.00'])]
    #[TestWith(['150.50'])]
    #[TestWith([150.0, '150.0'], 'float')]
    public function testRejectsCentsWithADecimalPointFromTheDatabase(string|float $value, ?string $given = null): void
    {
        $model = (new TestExampleModel())->setRawAttributes([
            'paid_in_cents' => $value,
            'paid_in_cents_currency' => TestExampleCurrencyEnum::USD->value,
        ]);

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Cents must be an integer or a numeric-string without a decimal point, "' . ($given ?? $value) . '" given.');

        $model->paid_in_cents;
    }

    // e.g. SQLite returns a decimal column as a float
    #[TestWith(['price_eur', 0.1 + 0.2, '0.30'])]
    #[TestWith(['price_eur', 19.99, '19.99'])]
    #[TestWith(['paid', 1.999, '2.00'], 'currency column')]
    #[TestWith(['price_eur', 1.005, '1.01'], 'half')]
    #[TestWith(['paid', -2.675, '-2.68'], 'negative half in a currency column')]
    public function testCastsAFloatFromTheDatabaseRoundedToThePrecision(string $attribute, float $value, string $expected): void
    {
        $model = (new TestExampleModel())->setRawAttributes([$attribute => $value, 'paid_currency' => 'EUR']);

        $this->assertSame($expected, $model->getAttribute($attribute)->getDecimal());
    }

    public function testCastsMoneyFromDecimalColumnWithHigherPrecision(): void
    {
        // e.g. a DECIMAL(10,4) column
        $money = (new TestExampleModel(['price_eur' => '19.9900']))->price_eur;

        $this->assertSame('19.99', $money->getDecimal());
    }

    public function testThrowsExceptionForNonZeroDigitsBeyondPrecisionFromDecimalColumn(): void
    {
        $model = (new TestExampleModel())->setRawAttributes(['price_eur' => '19.9950']);

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Amount must not have non-zero digits beyond the currency precision of 2 decimal places, "19.9950" given.');

        $model->price_eur;
    }

    public function testStoresCentsValueInDatabaseAttribute(): void
    {
        $model = self::fromDatabase(['paid_in_cents' => 100, 'paid_in_cents_currency' => 'USD']);

        $model->paid_in_cents = Money::fromCents('250', Currency::of('EUR'));

        $this->assertSame('250', $model->getRawAttribute('paid_in_cents'));
        $this->assertSame(TestExampleCurrencyEnum::EUR, $model->getAttribute('paid_in_cents_currency'));
    }

    public function testSetsNullMoneyAttribute(): void
    {
        $model = new TestExampleModel(['price_eur' => '1.00']);

        $model->price_eur = null;

        $this->assertNull($model->price_eur);
    }

    public function testStoresDecimalValueInDatabaseAttribute(): void
    {
        $model = new TestExampleModel(['price_eur' => '1.00']);

        $model->price_eur = new Money('123.45', Currency::of('EUR'));

        $this->assertSame('123.45', $model->getRawAttribute('price_eur'));
    }

    public function testStoresCurrencyCodeInSeparateColumn(): void
    {
        $model = self::fromDatabase(['paid' => '1.00', 'paid_currency' => 'USD']);

        $model->paid = new Money(3, Currency::of('GBP'));

        $this->assertSame('GBP', $model->getAttribute('paid_currency'));
    }

    public function testReturnsNullWhenCurrencyColumnIsNull(): void
    {
        $model = self::fromDatabase(['paid' => '1.00', 'paid_currency' => null]);

        $this->assertNull($model->paid);
    }

    public function testStoresCentsCastAsCentsNotDecimal(): void
    {
        $model = self::fromDatabase(['paid_in_cents' => 100, 'paid_in_cents_currency' => 'USD']);

        $model->paid_in_cents = Money::fromCents('299', Currency::of('EUR'));

        $this->assertSame('299', $model->getRawAttribute('paid_in_cents'));
        $this->assertSame('299', $model->paid_in_cents->getCents());
        $this->assertSame('2.99', $model->paid_in_cents->getDecimal());
    }

    public function testRejectsInvalidCurrencyCodes(): void
    {
        $model = self::fromDatabase(['price_eur' => '10.00', 'paid' => '5.00', 'paid_currency' => 'INVALID']);

        $this->expectException(InvalidCurrencyException::class);
        $this->expectExceptionMessage('Currency code must be a valid ISO 4217 code, "INVALID" given.');

        $model->getAttribute('paid');
    }

    public function testFormatsDifferentCurrencyPrecisionsWithoutLeakingFormatterState(): void
    {
        $modelJpy = self::fromDatabase(['paid' => '1000', 'paid_currency' => TestExampleCurrencyEnum::JPY->value]);
        $modelEur = new TestExampleModel(['price_eur' => '10.50']);

        $this->assertSame(0, $modelJpy->paid->getCurrency()->getPrecision());
        $this->assertSame('1000', $modelJpy->paid->getDecimal());

        $this->assertSame(2, $modelEur->price_eur->getCurrency()->getPrecision());
        $this->assertSame('10.50', $modelEur->price_eur->getDecimal());

        // JPY still has the correct precision after EUR
        $this->assertSame(0, $modelJpy->paid->getCurrency()->getPrecision());
    }

    public function testUsesTheSameCurrencyInstanceForFixedAndDynamicCurrency(): void
    {
        $model1 = new TestExampleModel(['price_eur' => '10.00']);
        $model2 = self::fromDatabase(['paid' => '20.00', 'paid_currency' => 'EUR']);

        $this->assertSame($model2->paid->getCurrency(), $model1->price_eur->getCurrency());
        $this->assertSame('EUR', $model1->price_eur->getCurrency()->getCode());
    }

    public function testAcceptsIntegerDecimalValuesThroughFromDecimal(): void
    {
        $model = new TestExampleModel(['price_eur' => '1.00']);

        $model->price_eur = Money::fromDecimal(50, Currency::of('EUR'));

        $this->assertSame('50.00', $model->price_eur->getDecimal());
        $this->assertSame('5000', $model->price_eur->getCents());
    }

    public function testDetectsZeroWithoutFloatConversion(): void
    {
        $model1 = new TestExampleModel(['price_eur' => '0.00']);
        $model2 = new TestExampleModel(['price_eur' => 0]);

        $this->assertTrue($model1->price_eur->isZero());
        $this->assertSame('0', $model1->price_eur->getCents());

        $this->assertTrue($model2->price_eur->isZero());
        $this->assertSame('0', $model2->price_eur->getCents());
    }

    public function testRejectsSettingDifferentCurrencyIntoFixedCurrencyCast(): void
    {
        $model = new TestExampleModel();

        $this->expectException(MoneyMismatchCurrencyException::class);

        $model->price_eur = Money::USD('10.00');
    }

    public function testRejectsInvalidMoneyCastStorageMode(): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage('Money cast storage must be "decimal" or "cents", "invalid" given.');

        Money::castUsing(['currency', 'invalid']);
    }

    #[TestWith(['12.3', '12.30'])]
    #[TestWith(['+012.3400', '12.34'], 'sign, leading zeros and zeros beyond the precision')]
    #[TestWith(['-0.00', '0.00'], 'negative zero')]
    #[TestWith([12, '12.00'])]
    #[TestWith([9007199254740993, '9007199254740993.00'], 'integer beyond 2^53')]
    public function testNormalizesANumericValueToTheDecimalOfTheCurrency(int|string $value, string $expected): void
    {
        $model = new TestExampleModel();

        $model->price_eur = $value;

        $this->assertSame($expected, $model->getRawAttribute('price_eur'));
        $this->assertSame($expected, $model->price_eur->getDecimal());
    }

    #[TestWith([12.345, '12.35'])]
    #[TestWith([0.1 + 0.2, '0.30'], 'result of a float calculation')]
    #[TestWith([1.005, '1.01'], 'half below in binary')]
    #[TestWith([-2.675, '-2.68'], 'negative half')]
    #[TestWith([-0.0, '0.00'], 'negative zero')]
    #[TestWith([100.0, '100.00'], 'integer')]
    #[TestWith([12345678901234.56, '12345678901234.60'], 'more than 15 significant digits')]
    public function testRoundsAFloatToTheDecimalOfTheCurrency(float $value, string $expected): void
    {
        $model = new TestExampleModel();

        $model->price_eur = $value;

        $this->assertSame($expected, $model->getRawAttribute('price_eur'));
        $this->assertSame($expected, $model->price_eur->getDecimal());
    }

    public function testRoundsAFloatToTheDecimalOfTheCurrencyWithFixedCurrency(): void
    {
        $this->assertSame('12.35', AsMoney::inDecimal('EUR')->set(new TestExampleModel(), 'amount', 12.345, []));
    }

    #[TestWith([INF, 'INF'])]
    #[TestWith([-INF, '-INF'])]
    #[TestWith([NAN, 'NAN'])]
    public function testRejectsAFloatThatIsNotFinite(float $value, string $given): void
    {
        $model = new TestExampleModel();

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Float must be a finite number, ' . $given . ' given.');

        $model->price_eur = $value;
    }

    #[TestWith(['paid', 'paid_currency', 12.5, '12.5'], 'float')]
    #[TestWith(['paid', 'paid_currency', 12, '12'], 'integer')]
    #[TestWith(['paid', 'paid_currency', '12.50', '"12.50"'], 'numeric-string')]
    #[TestWith(['paid', 'paid_currency', 'abc', '"abc"'], 'non-numeric string')]
    #[TestWith(['paid', 'paid_currency', true, 'bool'], 'boolean')]
    #[TestWith(['paid_in_cents', 'paid_in_cents_currency', 150, '150'], 'cents')]
    #[TestWith(['paid_in_cents', 'paid_in_cents_currency', '150', '"150"'], 'cents as a numeric-string')]
    public function testRejectsAValueOtherThanMoneyWithTheCurrencyColumn(string $attribute, string $column, mixed $value, string $given): void
    {
        // the currency is not read from the model, even when it is already set
        $model = self::fromDatabase(['paid_currency' => 'EUR', 'paid_in_cents_currency' => 'EUR']);

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Value of "' . $attribute . '" must be a Money instance, because its currency is stored in "' . $column . '", ' . $given . ' given. Assign e.g. Money::fromDecimal($amount, $currency).');

        $model->setAttribute($attribute, $value);
    }

    public function testRejectsAValueOtherThanMoneyWithTheCurrencyColumnWithoutReadingTheModel(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Value of "amount" must be a Money instance, because its currency is stored in "currency", 12.5 given. Assign e.g. Money::fromDecimal($amount, $currency).');

        AsMoney::inDecimal()->withCurrencyColumn('currency')->set(new TestExampleModel(), 'amount', 12.5, []);
    }

    public function testSetsNullWithTheCurrencyColumnAndKeepsTheCurrency(): void
    {
        $model = self::fromDatabase(['paid' => '1.00', 'paid_currency' => 'EUR']);

        $model->paid = null;

        $this->assertNull($model->paid);
        $this->assertNull($model->getRawAttribute('paid'));
        $this->assertSame('EUR', $model->paid_currency);
    }

    /**
     * @return iterable<string, array{string, numeric-string, non-empty-string, string, string, mixed}>
     */
    public static function dataFillsTheAmountAndTheCurrencyColumnWithMoneyProvider(): iterable
    {
        yield 'to a higher precision' => ['paid', '1.234', 'BHD', '1.234', 'paid_currency', 'BHD'];
        yield 'to a lower precision' => ['paid', '1000', 'JPY', '1000', 'paid_currency', 'JPY'];
        yield 'cents' => ['paid_in_cents', '1000', 'JPY', '1000', 'paid_in_cents_currency', TestExampleCurrencyEnum::JPY];
    }

    /**
     * @param numeric-string $decimal
     * @param non-empty-string $code
     */
    #[DataProvider('dataFillsTheAmountAndTheCurrencyColumnWithMoneyProvider')]
    public function testFillsTheAmountAndTheCurrencyColumnWithMoney(string $attribute, string $decimal, string $code, string $stored, string $column, mixed $currency): void
    {
        // an existing record with a currency of another precision
        $model = self::fromDatabase(['paid' => '1.00', 'paid_currency' => 'EUR', 'paid_in_cents' => '100', 'paid_in_cents_currency' => 'EUR']);
        $money = Money::fromDecimal($decimal, $code);

        $model->fill([$attribute => $money]);

        $this->assertSame($stored, $model->getRawAttribute($attribute));
        $this->assertSame($currency, $model->getAttribute($column));
        $this->assertTrue($money->equals($model->getAttribute($attribute)));
    }

    public function testFillsMoneyWhenTheCurrencyColumnIsInvalid(): void
    {
        $model = self::fromDatabase(['paid' => '1.00', 'paid_currency' => 'INVALID']);

        $model->fill(['paid' => Money::EUR('2')]);

        $this->assertSame('2.00', $model->paid->getDecimal());
        $this->assertSame('EUR', $model->paid_currency);
    }

    public function testRejectsANumericValueWithNonZeroDigitsBeyondThePrecision(): void
    {
        $model = new TestExampleModel();

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Amount must not have non-zero digits beyond the currency precision of 2 decimal places, "12.345" given.');

        $model->price_eur = '12.345';
    }

    #[TestWith(['1e2'])]
    #[TestWith([' 12'])]
    #[TestWith(['12 '])]
    #[TestWith(['.5'])]
    #[TestWith(['5.'])]
    public function testRejectsANumericValueThatIsNotAnAmount(string $value): void
    {
        $model = new TestExampleModel();

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Amount must be an integer or a number in decimal notation, "' . $value . '" given.');

        $model->price_eur = $value;
    }

    public function testChecksThePrecisionOfTheCurrencyColumnOnReading(): void
    {
        $model = self::fromDatabase(['paid_currency' => 'JPY', 'paid' => '1000.5']);

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Amount must not have non-zero digits beyond the currency precision of 0 decimal places, "1000.5" given.');

        $model->paid;
    }

    #[TestWith(['150', '150'])]
    #[TestWith(['+0150', '150'], 'sign and leading zeros')]
    #[TestWith(['-0', '0'], 'negative zero')]
    #[TestWith([150, '150'])]
    #[TestWith([PHP_INT_MAX, '9223372036854775807'], 'PHP_INT_MAX')]
    #[TestWith([PHP_INT_MIN, '-9223372036854775808'], 'PHP_INT_MIN')]
    public function testNormalizesANumericValueToCents(int|string $value, string $expected): void
    {
        $this->assertSame($expected, AsMoney::inCents('EUR')->set(new TestExampleModel(), 'amount', $value, []));
    }

    #[TestWith(['150.00'], 'zero fractional part')]
    #[TestWith(['150.50'])]
    #[TestWith(['150.'])]
    #[TestWith(['1e2'])]
    #[TestWith([' 150'])]
    public function testRejectsCentsThatAreNotAnInteger(string $value): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Cents must be an integer or a numeric-string without a decimal point, "' . $value . '" given.');

        AsMoney::inCents('EUR')->set(new TestExampleModel(), 'amount', $value, []);
    }

    // a number assigned to a cents cast is cents, which Money::fromCents() does not accept as a float either
    #[TestWith([150.0, '150.0'], 'integer')]
    #[TestWith([1.5, '1.5'])]
    #[TestWith([NAN, 'NAN'])]
    public function testRejectsAFloatInCents(float $value, string $given): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Cents must be an integer or a numeric-string without a decimal point, "' . $given . '" given.');

        AsMoney::inCents('EUR')->set(new TestExampleModel(), 'amount', $value, []);
    }

    #[TestWith(['abc', '"abc"'], 'non-numeric string')]
    #[TestWith([true, 'bool'], 'boolean')]
    #[TestWith([['1.00'], 'array'], 'array')]
    public function testRejectsSettingANonNumericValue(mixed $value, string $given): void
    {
        $model = new TestExampleModel();

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage("Value must be a Money instance or a number, {$given} given.");

        $model->price_eur = $value;
    }

    public function testRejectsACurrencyColumnOfAnInvalidType(): void
    {
        $model = self::fromDatabase(['paid' => '1.00', 'paid_currency' => 978]);
        $model->mergeCasts(['paid_currency' => 'integer']);

        $this->expectException(InvalidCurrencyException::class);
        $this->expectExceptionMessage('Currency must be a currency code or an instance of Currencyable, int given.');

        $model->getAttribute('paid');
    }

    public function testUsesTheDefaultCurrencyWhenTheCastHasNoCurrency(): void
    {
        $this->app->make('config')->set('money.default_currency', 'EUR');
        try {
            $money = Money::castUsing([])->get(new TestExampleModel(), 'price', '1.00', []);
        } finally {
            $this->app->make('config')->set('money.default_currency', null);
        }

        $this->assertInstanceOf(Money::class, $money);
        $this->assertSame(Currency::of('EUR'), $money->getCurrency());
    }

    public function testRejectsACastWithoutCurrencyWhenThereIsNoDefaultCurrency(): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage('Money cast requires currency argument.');

        Money::castUsing([]);
    }

    #[TestWith([':', '19.99', ':EUR,decimal'], 'only an empty currency')]
    #[TestWith([':,decimal', '19.99', ':EUR,decimal'], 'decimal')]
    #[TestWith([':,cents', 1999, ':EUR,cents'], 'cents')]
    #[TestWith([':,decimal,serialize', '19.99', ':EUR,decimal,serialize'], 'decimal serialized')]
    #[TestWith([':,cents,serialize', 1999, ':EUR,cents,serialize'], 'cents serialized')]
    public function testUsesTheDefaultCurrencyWhenTheCurrencyArgumentIsEmpty(string $arguments, int|string $value, string $expected): void
    {
        $this->app->make('config')->set('money.default_currency', 'EUR');
        try {
            $model = self::fromDatabase(['amount' => $value])->mergeCasts(['amount' => Money::class . $arguments]);
            $money = $model->getAttribute('amount');
            $cast = Money::castUsing(explode(',', substr($arguments, offset: 1)));
        } finally {
            $this->app->make('config')->set('money.default_currency', null);
        }

        $this->assertInstanceOf(Money::class, $money);
        $this->assertSame('19.99', $money->getDecimal());
        $this->assertSame(Currency::of('EUR'), $money->getCurrency());
        $this->assertSame(Money::class . $expected, (string) $cast);
    }

    #[TestWith([['']], 'only an empty currency')]
    #[TestWith([['', 'cents']], 'cents')]
    #[TestWith([['', 'decimal', 'serialize']], 'decimal serialized')]
    public function testRejectsAnEmptyCurrencyArgumentWhenThereIsNoDefaultCurrency(array $arguments): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage('Money cast requires currency argument.');

        Money::castUsing($arguments);
    }

    public function testRejectsAnEmptyCurrencyColumnOfTheBuilder(): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage('Money cast currency column must not be empty.');

        AsMoney::inCents()->withCurrencyColumn('');
    }

    public function testRejectsAnEmptyCurrencyOfTheBuilder(): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage('Money cast currency must not be empty.');

        AsMoney::inCents()->withCurrency('');
    }

    #[TestWith([Money::class . ':EUR,decimal,serialize', ['amount' => '19.99']], 'decimal')]
    #[TestWith([Money::class . ':EUR,cents,serialize', ['amount' => 1999]], 'cents')]
    #[TestWith([Money::class . ':currency,decimal,serialize', ['amount' => '19.99', 'currency' => 'EUR']], 'decimal with a currency column')]
    #[TestWith([Money::class . ':currency,cents,serialize', ['amount' => 1999, 'currency' => 'EUR']], 'cents with a currency column')]
    public function testSerializesMoneyToTheDecimal(string $cast, array $attributes): void
    {
        $model = self::fromDatabase($attributes)->mergeCasts(['amount' => $cast]);

        $this->assertInstanceOf(Money::class, $model->getAttribute('amount'));
        $this->assertSame('19.99', $model->attributesToArray()['amount']);
        $this->assertSame(['amount' => '19.99', ...array_diff_key($attributes, ['amount' => null])], $model->toArray());
        $this->assertSame(json_encode($model->toArray()), $model->toJson());
    }

    /**
     * @return iterable<string, array{CastsAttributes<\JosefTraxler\LaravelMoney\Contracts\Money, \JosefTraxler\LaravelMoney\Contracts\Money>, int|string, array<string, string>}>
     */
    public static function dataSerializesMoneyToTheDecimalByTheBuilderProvider(): iterable
    {
        yield 'decimal' => [AsMoney::inDecimal()->serializedAsDecimal()->withCurrency('EUR'), '19.99', ['amount' => '19.99']];
        yield 'cents' => [AsMoney::inCents()->serializedAsDecimal()->withCurrency('EUR'), 1999, ['amount' => '1999']];
        yield 'currency column' => [
            AsMoney::inCents()->serializedAsDecimal()->withCurrencyColumn('currency'),
            1999,
            ['amount' => '1999', 'currency' => 'EUR'],
        ];
    }

    /**
     * A cast built by AsMoney used directly, e.g. returned by castUsing() of a Castable.
     *
     * @param CastsAttributes<\JosefTraxler\LaravelMoney\Contracts\Money, \JosefTraxler\LaravelMoney\Contracts\Money> $cast
     * @param array<string, string> $stored
     */
    #[DataProvider('dataSerializesMoneyToTheDecimalByTheBuilderProvider')]
    public function testSerializesMoneyToTheDecimalByTheBuilder(CastsAttributes $cast, int|string $value, array $stored): void
    {
        $model = self::fromDatabase(['amount' => $value, 'currency' => 'EUR']);
        $money = $cast->get($model, 'amount', $value, $model->getAttributes());

        $this->assertInstanceOf(SerializesCastableAttributes::class, $cast);
        $this->assertInstanceOf(Money::class, $money);
        $this->assertSame('19.99', $cast->serialize($model, 'amount', $money, $model->getAttributes()));
        $this->assertNull($cast->serialize($model, 'amount', null, $model->getAttributes()));
        $this->assertSame($stored, $cast->set($model, 'amount', Money::EUR('19.99'), $model->getAttributes()));
    }

    public function testSerializesMoneyAssignedToTheModel(): void
    {
        $model = (new TestExampleModel())->mergeCasts(['amount' => Money::class . ':currency,cents,serialize']);

        $model->setAttribute('amount', Money::JPY('1500'));

        $this->assertSame('{"amount":"1500","currency":"JPY"}', $model->toJson());
    }

    public function testSerializesMoneyToTheDecimalInAnApiResource(): void
    {
        $model = self::fromDatabase(['amount' => '19.99'])->mergeCasts(['amount' => Money::class . ':EUR,decimal,serialize']);

        $this->assertSame(['amount' => '19.99'], JsonResource::make($model)->resolve(new Request()));
    }

    #[TestWith([Money::class . ':EUR,decimal,serialize'])]
    #[TestWith([Money::class . ':currency,cents,serialize'], 'currency column')]
    public function testSerializesNullMoneyAsNull(string $cast): void
    {
        $model = self::fromDatabase(['amount' => null])->mergeCasts(['amount' => $cast]);

        $this->assertSame(['amount' => null], $model->toArray());
        $this->assertSame('{"amount":null}', $model->toJson());
    }

    public function testKeepsMoneyInTheArrayWithoutTheSerializeOption(): void
    {
        $model = self::fromDatabase(['price_eur' => '19.99', 'paid_in_cents' => 1999, 'paid_in_cents_currency' => 'USD']);

        $this->assertInstanceOf(Money::class, $model->toArray()['price_eur']);
        $this->assertInstanceOf(Money::class, $model->attributesToArray()['paid_in_cents']);
        $this->assertSame(
            '{"price_eur":{"decimal":"19.99","currency":"EUR"},"paid_in_cents":{"decimal":"19.99","currency":"USD"},"paid_in_cents_currency":"USD"}',
            $model->toJson(),
        );
    }

    public function testImplementsSerializationOnlyWithTheOption(): void
    {
        $builder = AsMoney::inCents();

        $this->assertInstanceOf(SerializesCastableAttributes::class, $builder->serializedAsDecimal()->withCurrency('EUR'));
        $this->assertNotInstanceOf(SerializesCastableAttributes::class, $builder->withCurrency('EUR'));
        $this->assertNotInstanceOf(SerializesCastableAttributes::class, AsMoney::inDecimal('EUR'));
        $this->assertNotInstanceOf(SerializesCastableAttributes::class, Money::castUsing(['currency', 'cents']));
        $this->assertInstanceOf(SerializesCastableAttributes::class, Money::castUsing(['currency', 'cents', 'serialize']));
    }

    public function testStoresMoneyTheSameWayWithTheSerializeOption(): void
    {
        $model = (new TestExampleModel())->mergeCasts(['amount' => Money::class . ':currency,cents,serialize']);

        $model->setAttribute('amount', Money::EUR('19.99'));

        $this->assertSame('1999', $model->getRawAttribute('amount'));
        $this->assertSame('EUR', $model->getRawAttribute('currency'));
    }

    /**
     * @param list<non-empty-string> $arguments
     */
    #[TestWith([['EUR', 'decimal', 'serialized'], 'serialized'])]
    #[TestWith([['EUR', 'decimal', 'Serialize'], 'Serialize'], 'case')]
    #[TestWith([['currency', 'cents', 'serialize', 'serialize'], 'serialize,serialize'], 'repeated')]
    #[TestWith([['EUR', 'decimal', 'serialize', 'json'], 'serialize,json'], 'more options')]
    public function testRejectsAnUnsupportedOptionAfterTheStorage(array $arguments, string $given): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage(sprintf('Money cast option after the storage must be "serialize", "%s" given.', $given));

        Money::castUsing($arguments);
    }

    public function testConvertsTheBuilderInCastsOfAModelToTheStringNotation(): void
    {
        $casts = (new TestExampleBuilderModel())->getCasts();

        $this->assertSame(Money::class . ':EUR,decimal', $casts['price_eur']);
        $this->assertSame(Money::class . ':paid_currency,decimal', $casts['paid']);
        $this->assertSame(Money::class . ':paid_in_cents_currency,cents', $casts['paid_in_cents']);
        $this->assertSame(Money::class . ':USD,cents,serialize', $casts['fee']);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function dataCastsTheSameByTheBuilderInCastsAsByTheStringNotationProvider(): iterable
    {
        yield 'fixed currency' => ['price_eur', ['price_eur' => '19.99']];
        yield 'currency column' => ['paid', ['paid' => '19.99', 'paid_currency' => 'EUR']];
        yield 'cents with a currency column of an enum' => ['paid_in_cents', ['paid_in_cents' => 1999, 'paid_in_cents_currency' => 'EUR']];
        yield 'cents with an enum currency serialized to the decimal' => ['fee', ['fee' => 1999]];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('dataCastsTheSameByTheBuilderInCastsAsByTheStringNotationProvider')]
    public function testCastsTheSameByTheBuilderInCastsAsByTheStringNotation(string $attribute, array $attributes): void
    {
        $byString = self::fromDatabase($attributes)->mergeCasts(['fee' => Money::class . ':USD,cents,serialize']);
        $byBuilder = (new TestExampleBuilderModel())->setRawAttributes($attributes, sync: true);
        $currency = $byString->getAttribute($attribute)->getCurrency();

        $this->assertTrue($byString->getAttribute($attribute)->equals($byBuilder->getAttribute($attribute)));
        $this->assertEquals($byString->toArray(), $byBuilder->toArray());
        $this->assertSame($byString->toJson(), $byBuilder->toJson());

        $byString->setAttribute($attribute, Money::fromDecimal('2.50', $currency));
        $byBuilder->setAttribute($attribute, Money::fromDecimal('2.50', $currency));

        $this->assertSame($byString->getAttributes(), $byBuilder->getAttributes());
    }

    public function testRejectsADifferentCurrencyByTheBuilderInCasts(): void
    {
        $model = new TestExampleBuilderModel();

        $this->expectException(MoneyMismatchCurrencyException::class);

        $model->fee = Money::EUR('10.00');
    }

    /**
     * @return iterable<string, array{string, mixed, list<string>}>
     */
    public static function dataShowsTheCastInTheStackTraceProvider(): iterable
    {
        yield 'invalid amount' => ['price_eur', 'abc', [MoneyCast::class . '->set']];
        yield 'different currency' => ['price_eur', Money::USD('10.00'), [MoneyCast::class . '->set']];
        yield 'serialized to the decimal' => [
            'fee',
            Money::EUR('10.00'),
            [MoneyCast::class . '->set', DecimalSerializedMoneyCast::class . '->set'],
        ];
    }

    /**
     * @param list<string> $calls the calls of the casts in the stack trace, from the innermost one
     */
    #[DataProvider('dataShowsTheCastInTheStackTraceProvider')]
    public function testShowsTheCastInTheStackTrace(string $attribute, mixed $value, array $calls): void
    {
        try {
            (new TestExampleBuilderModel())->setAttribute($attribute, $value);
            $this->fail('The cast did not throw.');
        } catch (MoneyException $exception) {
            $casts = array_filter($exception->getTrace(), fn (array $frame): bool => isset($frame['class'])
                && str_starts_with($frame['class'], 'JosefTraxler\\LaravelMoney\\Casts\\'));
            $call = fn (array $frame): string => $frame['class'] . ($frame['type'] ?? '') . $frame['function'];

            $this->assertSame($calls, array_values(array_map($call, $casts)));
            $this->assertStringNotContainsString('@anonymous', $exception->getTraceAsString());
        }
    }

    #[TestWith([MoneyCast::class])]
    #[TestWith([DecimalSerializedMoneyCast::class])]
    public function testCastIsFinalAndInternal(string $class): void
    {
        $reflection = new \ReflectionClass($class);

        $this->assertTrue($reflection->isFinal());
        $this->assertMatchesRegularExpression('~^\s*\*\s*@internal\b~m', (string) $reflection->getDocComment());
    }

    /**
     * @return iterable<string, array{CastsAttributes<\JosefTraxler\LaravelMoney\Contracts\Money, \JosefTraxler\LaravelMoney\Contracts\Money>&\Stringable, string}>
     */
    public static function dataConvertsTheCastToTheStringNotationProvider(): iterable
    {
        yield 'decimal' => [AsMoney::inDecimal('EUR'), ':EUR,decimal'];
        yield 'cents' => [AsMoney::inCents()->withCurrency('EUR'), ':EUR,cents'];
        yield 'lowercase code' => [AsMoney::inDecimal('eur'), ':EUR,decimal'];
        yield 'enum' => [AsMoney::inDecimal(TestExampleCurrencyEnum::JPY), ':JPY,decimal'];
        yield 'currency' => [AsMoney::inCents(Currency::of('CZK')), ':CZK,cents'];
        yield 'currency column' => [AsMoney::inDecimal()->withCurrencyColumn('currency'), ':currency,decimal'];
        yield 'lowercase currency column like a code' => [AsMoney::inDecimal()->withCurrencyColumn('eur'), ':eur,decimal'];
        yield 'serialized' => [AsMoney::inDecimal()->serializedAsDecimal()->withCurrency('EUR'), ':EUR,decimal,serialize'];
        yield 'serialized with a currency column' => [AsMoney::inCents()->serializedAsDecimal()->withCurrencyColumn('currency'), ':currency,cents,serialize'];
    }

    /**
     * @param CastsAttributes<\JosefTraxler\LaravelMoney\Contracts\Money, \JosefTraxler\LaravelMoney\Contracts\Money>&\Stringable $cast
     */
    #[DataProvider('dataConvertsTheCastToTheStringNotationProvider')]
    public function testConvertsTheCastToTheStringNotation(CastsAttributes $cast, string $expected): void
    {
        $this->assertSame(Money::class . $expected, (string) $cast);
        // the string notation is resolved by castUsing() to the same cast
        $this->assertSame(Money::class . $expected, (string) Money::castUsing(explode(',', substr($expected, offset: 1))));
    }

    public function testConvertsTheCastWithTheDefaultCurrencyToTheStringNotation(): void
    {
        $this->app->make('config')->set('money.default_currency', 'EUR');
        try {
            $cast = Money::castUsing([]);
        } finally {
            $this->app->make('config')->set('money.default_currency', null);
        }

        $this->assertSame(Money::class . ':EUR,decimal', (string) $cast);
    }

    /**
     * @param array{0?: string, 1?: non-empty-string, 2?: non-empty-string} $arguments
     */
    #[TestWith([['EUR']])]
    #[TestWith([['paid_currency', 'cents']])]
    #[TestWith([['EUR', 'decimal', 'serialize']])]
    public function testReturnsTheSameCastForTheSameArguments(array $arguments): void
    {
        $this->assertSame(Money::castUsing($arguments), Money::castUsing($arguments));
    }

    /**
     * @param array{0?: string, 1?: non-empty-string, 2?: non-empty-string} $arguments
     * @param array{0?: string, 1?: non-empty-string, 2?: non-empty-string} $otherArguments
     */
    #[TestWith([['EUR'], ['USD']])]
    #[TestWith([['EUR', 'decimal'], ['EUR', 'cents']])]
    #[TestWith([['paid_currency'], ['paid_currency', 'decimal', 'serialize']])]
    #[TestWith([['EUR'], ['eur']], 'a currency code and a column')]
    public function testReturnsAnotherCastForOtherArguments(array $arguments, array $otherArguments): void
    {
        $cast = Money::castUsing($arguments);
        $otherCast = Money::castUsing($otherArguments);

        $this->assertNotSame($cast, $otherCast);
        $this->assertNotSame((string) $cast, (string) $otherCast);
    }

    public function testSharesTheCastAmongModels(): void
    {
        $first = self::fromDatabase(['paid' => '1.00', 'paid_currency' => 'USD']);
        $second = self::fromDatabase(['paid' => '2.00', 'paid_currency' => 'EUR']);

        $this->assertSame(Currency::of('USD'), $first->paid->getCurrency());
        $this->assertSame(Currency::of('EUR'), $second->paid->getCurrency());
        $this->assertSame('1.00', $first->paid->getDecimal());
        $this->assertSame('2.00', $second->paid->getDecimal());
        $this->assertSame(Money::castUsing(['paid_currency']), Money::castUsing(['paid_currency']));
    }

    /**
     * @param array{0?: string, 1?: non-empty-string} $arguments
     */
    #[TestWith([[]])]
    #[TestWith([['', 'cents']])]
    public function testUsesTheCurrentDefaultCurrencyForTheCastWithoutCurrency(array $arguments): void
    {
        $config = $this->app->make('config');
        try {
            $config->set('money.default_currency', 'EUR');
            $eur = Money::castUsing($arguments);
            $config->set('money.default_currency', 'USD');
            $usd = Money::castUsing($arguments);
            $config->set('money.default_currency', 'EUR');
            $eurAgain = Money::castUsing($arguments);
        } finally {
            $config->set('money.default_currency', null);
        }

        $this->assertStringStartsWith(Money::class . ':EUR,', (string) $eur);
        $this->assertStringStartsWith(Money::class . ':USD,', (string) $usd);
        $this->assertSame($eur, $eurAgain);
    }

    public function testRejectsTheCastWithoutCurrencyAgainAfterTheDefaultCurrencyIsRemoved(): void
    {
        $config = $this->app->make('config');
        try {
            $config->set('money.default_currency', 'EUR');
            Money::castUsing([]);
        } finally {
            $config->set('money.default_currency', null);
        }

        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage('Money cast requires currency argument.');

        Money::castUsing([]);
    }

    public function testRejectsArgumentsJoinedByACommaAfterTheSameArgumentsSeparately(): void
    {
        Money::castUsing(['EUR', 'decimal', 'serialize']);

        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage('Money cast storage must be "decimal" or "cents", "decimal,serialize" given.');

        Money::castUsing(['EUR', 'decimal,serialize']);
    }

    public function testRejectsAnInvalidCastOnEveryCall(): void
    {
        $message = 'Money cast storage must be "decimal" or "cents", "invalid" given.';
        $messages = [];
        for ($i = 0; $i < 2; $i++) {
            try {
                Money::castUsing(['EUR', 'invalid']);
            } catch (InvalidCastException $exception) {
                $messages[] = $exception->getMessage();
            }
        }

        $this->assertSame([$message, $message], $messages);
    }

    /**
     * @return iterable<string, array{\Closure(): \Stringable, string}>
     */
    public static function dataRejectsACastThatCannotBeWrittenInTheStringNotationProvider(): iterable
    {
        yield 'currency other than a code' => [
            fn () => AsMoney::inDecimal('EURO'),
            'Money cast currency in casts() of a model must be a three-letter currency code, "EURO" given.',
        ];
        yield 'currency column like a code' => [
            fn () => AsMoney::inDecimal()->withCurrencyColumn('EUR'),
            'Money cast currency column in casts() of a model must not be a three-letter uppercase code or contain a comma, "EUR" given, use the cast in castUsing() of a Castable.',
        ];
        yield 'currency column with a comma' => [
            fn () => AsMoney::inCents()->serializedAsDecimal()->withCurrencyColumn('currency,code'),
            'Money cast currency column in casts() of a model must not be a three-letter uppercase code or contain a comma, "currency,code" given, use the cast in castUsing() of a Castable.',
        ];
        yield 'builder without a storage' => [
            fn () => (new MoneyCastBuilder(
                getMoney: fn ($value, $currency) => Money::fromDecimal($value, $currency),
                setMoney: fn ($money) => $money->getDecimal(),
                normalizeValue: fn ($value) => $value,
            ))->withCurrency('EUR'),
            'Money cast built by MoneyCastBuilder without a storage cannot be used in casts() of a model, use it in castUsing() of a Castable or build it by AsMoney.',
        ];
    }

    /**
     * @param \Closure(): \Stringable $cast
     */
    #[DataProvider('dataRejectsACastThatCannotBeWrittenInTheStringNotationProvider')]
    public function testRejectsACastThatCannotBeWrittenInTheStringNotation(\Closure $cast, string $message): void
    {
        $this->expectException(InvalidCastException::class);
        $this->expectExceptionMessage($message);

        (new TestExampleModel())->mergeCasts(['amount' => $cast()]);
    }

    public function testUsesTheBuilderInCastUsingOfACastable(): void
    {
        $model = self::fromDatabase(['amount' => 1999, 'currency' => 'EUR'])->mergeCasts(['amount' => TestExampleMoneyCast::class]);

        $this->assertSame('19.99', $model->getAttribute('amount')->getDecimal());
        $this->assertSame(['amount' => '19.99', 'currency' => 'EUR'], $model->toArray());

        $model->setAttribute('amount', Money::JPY('1500'));

        $this->assertSame(['amount' => '1500', 'currency' => 'JPY'], $model->getAttributes());
    }

    public function testCreatesEachBuilderOnce(): void
    {
        $this->assertSame(AsMoney::inDecimal(), AsMoney::inDecimal());
        $this->assertSame(AsMoney::inCents(), AsMoney::inCents());
    }

    /**
     * A model read from the database, whose attributes are not assigned through the casts.
     *
     * @param array<string, mixed> $attributes
     */
    private static function fromDatabase(array $attributes): TestExampleModel
    {
        return (new TestExampleModel())->setRawAttributes($attributes, sync: true);
    }
}
