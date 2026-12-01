<?php

declare(strict_types=1);

namespace Tests\Unit;

use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCastException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\MoneyMismatchCurrencyException;
use JosefTraxler\LaravelMoney\Money;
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

    public function testCastsMoneyInCentsFromDecimalColumn(): void
    {
        // e.g. MySQL returns a DECIMAL(10,2) column as a string with zero decimal places
        $money = (new TestExampleModel([
            'paid_in_cents' => '150.00',
            'paid_in_cents_currency' => TestExampleCurrencyEnum::USD,
        ]))->paid_in_cents;

        $this->assertSame('1.50', $money->getDecimal());
        $this->assertSame('150', $money->getCents());
    }

    public function testThrowsExceptionForCentsWithNonZeroFractionalPartFromDecimalColumn(): void
    {
        $model = new TestExampleModel([
            'paid_in_cents' => '150.50',
            'paid_in_cents_currency' => TestExampleCurrencyEnum::USD,
        ]);

        $this->expectException(InvalidNumberException::class);
        $this->expectExceptionMessage('Cents must not have a non-zero fractional part, "150.50" given.');

        $model->paid_in_cents;
    }

    public function testCastsMoneyFromDecimalColumnWithHigherPrecision(): void
    {
        // e.g. a DECIMAL(10,4) column
        $money = (new TestExampleModel(['price_eur' => '19.9900']))->price_eur;

        $this->assertSame('19.99', $money->getDecimal());
    }

    public function testThrowsExceptionForNonZeroDigitsBeyondPrecisionFromDecimalColumn(): void
    {
        $model = new TestExampleModel(['price_eur' => '19.9950']);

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

    public function testStoresANumericValueAsItIs(): void
    {
        $model = new TestExampleModel();

        $model->price_eur = '12.3';

        $this->assertSame('12.3', $model->getRawAttribute('price_eur'));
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
