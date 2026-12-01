<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Casts\AsMoney;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleCurrencyEnum;
use Tests\Examples\TestExampleModel;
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
        $model = new TestExampleModel(['paid' => '1.00', 'paid_currency' => 'USD']);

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
        $model = new TestExampleModel(['paid' => '1.00', 'paid_currency' => 'USD']);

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
        $money = (new TestExampleModel([
            'paid_in_cents' => 150,
            'paid_in_cents_currency' => TestExampleCurrencyEnum::USD,
        ]))->paid_in_cents;

        $this->assertInstanceOf(Money::class, $money);
        $this->assertSame('1.50', $money->getDecimal());
        $this->assertSame('150', $money->getCents());
        $this->assertSame(Currency::of(TestExampleCurrencyEnum::USD), $money->getCurrency());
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
        $model = new TestExampleModel(['paid_in_cents' => 100, 'paid_in_cents_currency' => 'USD']);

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
        $model = new TestExampleModel(['paid' => '1.00', 'paid_currency' => 'USD']);

        $model->paid = new Money(3, Currency::of('GBP'));

        $this->assertSame('GBP', $model->getAttribute('paid_currency'));
    }

    public function testReturnsNullWhenCurrencyColumnIsNull(): void
    {
        $model = new TestExampleModel(['paid' => '1.00', 'paid_currency' => null]);

        $this->assertNull($model->paid);
    }

    public function testStoresCentsCastAsCentsNotDecimal(): void
    {
        $model = new TestExampleModel(['paid_in_cents' => 100, 'paid_in_cents_currency' => 'USD']);

        $model->paid_in_cents = Money::fromCents('299', Currency::of('EUR'));

        $this->assertSame('299', $model->getRawAttribute('paid_in_cents'));
        $this->assertSame('299', $model->paid_in_cents->getCents());
        $this->assertSame('2.99', $model->paid_in_cents->getDecimal());
    }

    public function testRejectsInvalidCurrencyCodes(): void
    {
        $model = new TestExampleModel(['price_eur' => '10.00', 'paid' => '5.00', 'paid_currency' => 'INVALID']);

        $this->expectException(InvalidCurrencyException::class);
        $this->expectExceptionMessage('Currency code must be a valid ISO 4217 code, "INVALID" given.');

        $model->getAttribute('paid');
    }

    public function testFormatsDifferentCurrencyPrecisionsWithoutLeakingFormatterState(): void
    {
        $modelJpy = new TestExampleModel(['paid' => '1000', 'paid_currency' => TestExampleCurrencyEnum::JPY->value]);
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
        $model2 = new TestExampleModel(['paid' => '20.00', 'paid_currency' => 'EUR']);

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

    #[TestWith(['1000.00', '1000.00'])]
    #[TestWith(['1000.5', '1000.5'], 'digits beyond the precision are checked on reading')]
    #[TestWith([12, 12])]
    public function testStoresANumericValueWithTheCurrencyColumnWithoutRoundingToThePrecision(int|string $value, int|string $expected): void
    {
        $model = new TestExampleModel(['paid_currency' => 'JPY']);

        $model->paid = $value;

        $this->assertSame($expected, $model->getRawAttribute('paid'));
    }

    #[TestWith(['price_eur', 0.1 + 0.2], 'fixed currency')]
    #[TestWith(['price_eur', 12.345], 'fixed currency, digits beyond the precision')]
    #[TestWith(['price_eur', INF], 'fixed currency, INF')]
    #[TestWith(['price_eur', NAN], 'fixed currency, NAN')]
    #[TestWith(['paid', 0.1 + 0.2], 'currency column')]
    #[TestWith(['paid', 100.0], 'currency column, integer')]
    #[TestWith(['paid', -INF], 'currency column, -INF')]
    #[TestWith(['paid_in_cents', 150.0], 'cents')]
    public function testRejectsAFloat(string $attribute, float $value): void
    {
        $model = new TestExampleModel(['paid_currency' => 'EUR', 'paid_in_cents_currency' => 'EUR']);

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Float amount cannot be assigned to a money cast, use a numeric-string or Money, e.g. Money::fromDecimal() rounds a float to the currency precision.');

        $model->setAttribute($attribute, $value);
    }

    public function testRejectsAFloatInCentsWithFixedCurrency(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Float amount cannot be assigned to a money cast, use a numeric-string or Money, e.g. Money::fromDecimal() rounds a float to the currency precision.');

        AsMoney::inCents('EUR')->set(new TestExampleModel(), 'amount', 150.0, []);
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

    public function testRejectsANumericValueThatIsNotAnAmountWithTheCurrencyColumn(): void
    {
        $model = new TestExampleModel(['paid_currency' => 'EUR']);

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Amount must be an integer or a number in decimal notation, "1e2" given.');

        $model->paid = '1e2';
    }

    public function testStoresANumericValueWhenTheCurrencyIsNotKnownYet(): void
    {
        // the attributes are filled in the given order, so the currency is set after the amount
        $model = new TestExampleModel(['paid' => '12.3', 'paid_currency' => 'EUR']);

        $this->assertSame('12.3', $model->getRawAttribute('paid'));
        $this->assertSame('12.30', $model->paid->getDecimal());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function dataChangesTheAmountAndTheCurrencyColumnTogetherProvider(): iterable
    {
        foreach (self::fillInBothOrders('1.234', 'BHD') as $order => $attributes) {
            yield "to a higher precision, {$order}" => [$attributes, 'BHD', '1.234'];
        }
        foreach (self::fillInBothOrders('1000', 'JPY') as $order => $attributes) {
            yield "to a lower precision, {$order}" => [$attributes, 'JPY', '1000'];
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('dataChangesTheAmountAndTheCurrencyColumnTogetherProvider')]
    public function testChangesTheAmountAndTheCurrencyColumnTogether(array $attributes, string $currency, string $expectedDecimal): void
    {
        // an existing record with a currency of another precision
        $model = (new TestExampleModel())->setRawAttributes(['paid' => '1.00', 'paid_currency' => 'EUR'], sync: true);

        $model->fill($attributes);

        $this->assertSame($expectedDecimal, $model->paid->getDecimal());
        $this->assertSame(Currency::of($currency), $model->paid->getCurrency());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function dataRejectsAFloatWhenChangingTheAmountAndTheCurrencyColumnTogetherProvider(): iterable
    {
        foreach (self::fillInBothOrders(1.234, 'BHD') as $order => $attributes) {
            yield "to a higher precision, {$order}" => [$attributes];
        }
        foreach (self::fillInBothOrders(1000.0, 'JPY') as $order => $attributes) {
            yield "to a lower precision, {$order}" => [$attributes];
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('dataRejectsAFloatWhenChangingTheAmountAndTheCurrencyColumnTogetherProvider')]
    public function testRejectsAFloatWhenChangingTheAmountAndTheCurrencyColumnTogether(array $attributes): void
    {
        $model = (new TestExampleModel())->setRawAttributes(['paid' => '1.00', 'paid_currency' => 'EUR'], sync: true);

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Float amount cannot be assigned to a money cast, use a numeric-string or Money, e.g. Money::fromDecimal() rounds a float to the currency precision.');

        $model->fill($attributes);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function fillInBothOrders(float|string $amount, string $currency): array
    {
        return [
            'amount first' => ['paid' => $amount, 'paid_currency' => $currency],
            'currency first' => ['paid_currency' => $currency, 'paid' => $amount],
        ];
    }

    public function testChangesTheAmountAndTheCurrencyColumnOfAnInvalidCurrencyTogether(): void
    {
        $model = (new TestExampleModel())->setRawAttributes(['paid' => '1.00', 'paid_currency' => 'INVALID'], sync: true);

        $model->fill(['paid' => '2', 'paid_currency' => 'EUR']);

        $this->assertSame('2.00', $model->paid->getDecimal());
    }

    public function testChecksThePrecisionOfTheCurrencyColumnOnReading(): void
    {
        $model = new TestExampleModel(['paid_currency' => 'JPY', 'paid' => '1000.5']);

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
        $model = new TestExampleModel(['paid_in_cents_currency' => 'EUR']);

        $model->paid_in_cents = $value;

        $this->assertSame($expected, $model->getRawAttribute('paid_in_cents'));
        $this->assertSame($expected, $model->paid_in_cents->getCents());
    }

    public function testNormalizesANumericValueToCentsWhenTheCurrencyIsNotKnownYet(): void
    {
        $model = new TestExampleModel(['paid_in_cents' => '+0150', 'paid_in_cents_currency' => 'EUR']);

        $this->assertSame('150', $model->getRawAttribute('paid_in_cents'));
        $this->assertSame('1.50', $model->paid_in_cents->getDecimal());
    }

    public function testNormalizesANumericValueToCentsWithFixedCurrency(): void
    {
        $this->assertSame('150', AsMoney::inCents('EUR')->set(new TestExampleModel(), 'amount', '+0150', []));
    }

    #[TestWith(['150.00'], 'zero fractional part')]
    #[TestWith(['150.50'])]
    #[TestWith(['150.'])]
    #[TestWith(['1e2'])]
    #[TestWith([' 150'])]
    public function testRejectsCentsThatAreNotAnInteger(string $value): void
    {
        $model = new TestExampleModel(['paid_in_cents_currency' => 'EUR']);

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Cents must be an integer or a numeric-string without a decimal point, "' . $value . '" given.');

        $model->paid_in_cents = $value;
    }

    public function testRejectsCentsThatAreNotAnIntegerWhenTheCurrencyIsNotKnownYet(): void
    {
        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Cents must be an integer or a numeric-string without a decimal point, "150.00" given.');

        new TestExampleModel(['paid_in_cents' => '150.00', 'paid_in_cents_currency' => 'EUR']);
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
        $model = new TestExampleModel(['paid' => '1.00', 'paid_currency' => 978]);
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
}
