<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\Translator;
use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use JosefTraxler\LaravelMoney\Support\FloatConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Examples\TestExampleCurrencyEnum;
use Tests\Examples\TestExampleMoney;
use Tests\Examples\TestExampleStatusEnum;
use Tests\TestCase;

final class MoneyAmountRuleTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->app->make('config')->set('money.default_currency', null);
        $this->translator()->setLocale('en');

        parent::tearDown();
    }

    #[DataProvider('dataValidatesAmountByPrecisionOfCurrencyProvider')]
    public function testValidatesAmountByPrecisionOfCurrency(mixed $amount, string $currency, ?string $error): void
    {
        $this->assertSame($error, self::error(['price' => $amount], ['price' => [MoneyAmount::currency($currency)]]));
        $this->assertSame($error, self::error(['price' => $amount], ['price' => 'money:' . $currency]));
    }

    /**
     * @return iterable<string, array{mixed, string, ?string}>
     */
    public static function dataValidatesAmountByPrecisionOfCurrencyProvider(): iterable
    {
        $twoPlaces = 'The price field must have at most 2 decimal places in EUR.';
        $notNumber = 'The price field must be a number.';

        yield 'decimal' => ['19.99', 'EUR', null];
        yield 'fewer decimal places' => ['19.9', 'EUR', null];
        yield 'integer string' => ['19', 'EUR', null];
        yield 'zeros beyond precision' => ['19.9900', 'EUR', null];
        yield 'negative' => ['-19.99', 'EUR', null];
        yield 'plus sign' => ['+19.99', 'EUR', null];
        yield 'leading zeros' => ['0019.99', 'EUR', null];
        yield 'integer' => [19, 'EUR', null];
        yield 'float' => [19.99, 'EUR', null];
        yield 'float with a binary error' => [0.1 + 0.2, 'EUR', null];
        yield 'negative float' => [-19.99, 'EUR', null];
        yield 'more decimal places' => ['19.999', 'EUR', $twoPlaces];
        yield 'non-zero digit after zeros' => ['19.9901', 'EUR', $twoPlaces];
        yield 'negative with more decimal places' => ['-0.001', 'EUR', $twoPlaces];
        yield 'float with more decimal places' => [19.999, 'EUR', $twoPlaces];
        yield 'JPY whole number' => ['1500', 'JPY', null];
        yield 'JPY zeros' => ['1500.00', 'JPY', null];
        yield 'JPY decimal' => ['1500.5', 'JPY', 'The price field must be a whole number in JPY.'];
        yield 'JPY float' => [1500.5, 'JPY', 'The price field must be a whole number in JPY.'];
        yield 'BHD three places' => ['1.234', 'BHD', null];
        yield 'BHD four places' => ['1.2345', 'BHD', 'The price field must have at most 3 decimal places in BHD.'];
        yield 'exponent' => ['1e2', 'EUR', $notNumber];
        yield 'leading space' => [' 12', 'EUR', $notNumber];
        yield 'trailing newline' => ["12\n", 'EUR', $notNumber];
        yield 'no integer digits' => ['.5', 'EUR', $notNumber];
        yield 'no fraction digits' => ['5.', 'EUR', $notNumber];
        yield 'decimal comma' => ['19,99', 'EUR', $notNumber];
        yield 'text' => ['abc', 'EUR', $notNumber];
        yield 'NAN' => [NAN, 'EUR', $notNumber];
        yield 'INF' => [INF, 'EUR', $notNumber];
        yield 'boolean' => [true, 'EUR', $notNumber];
        yield 'null' => [null, 'EUR', $notNumber];
        yield 'array' => [['19.99'], 'EUR', $notNumber];
        yield 'object' => [new \stdClass(), 'EUR', $notNumber];
        yield 'money' => [Money::EUR('19.99'), 'EUR', null];
        yield 'money of a custom class' => [TestExampleMoney::fromDecimal('19.99', 'EUR'), 'EUR', null];
        yield 'JPY money' => [Money::JPY('1500'), 'JPY', null];
        yield 'money in another currency' => [Money::USD('19.99'), 'EUR', 'The price field has an invalid currency.'];
    }

    public function testTranslatesChoiceOfDecimalPlaces(): void
    {
        $this->app->make('config')->set('money.currencies.XAD.precision', 1);

        $this->assertSame(
            'The price field must have at most 1 decimal place in XAD.',
            self::error(['price' => '1.25'], ['price' => 'money:XAD']),
        );
    }

    public function testLeavesEmptyAmountToRequiredAndNullable(): void
    {
        $this->assertNull(self::error(['price' => ''], ['price' => 'money:EUR']));
        $this->assertNull(self::error([], ['price' => [MoneyAmount::currency('EUR')]]));
        $this->assertNull(self::error(['price' => null], ['price' => ['nullable', 'money:EUR']]));
        $this->assertSame('The price field is required.', self::error(['price' => ''], ['price' => ['required', 'money:EUR']]));
    }

    public function testCombinesWithNumericAndSizeRules(): void
    {
        $rules = ['price' => ['required', 'money:EUR', 'numeric', 'min:0.01']];

        $this->assertNull(self::error(['price' => '0.01'], $rules));
        $this->assertSame('The price field must be at least 0.01.', self::error(['price' => '0'], $rules));
        $this->assertSame('The price field must have at most 2 decimal places in EUR.', self::error(['price' => '0.001'], $rules));
    }

    public function testAcceptsCurrencyable(): void
    {
        $this->assertNull(self::error(['price' => '1500'], ['price' => [MoneyAmount::currency(TestExampleCurrencyEnum::JPY)]]));
        $this->assertSame(
            'The price field must be a whole number in JPY.',
            self::error(['price' => '1500.5'], ['price' => [MoneyAmount::currency(TestExampleCurrencyEnum::JPY)]]),
        );
    }

    #[DataProvider('dataFailsForInvalidGivenCurrencyProvider')]
    public function testFailsForInvalidGivenCurrency(mixed $currency): void
    {
        $this->assertSame(
            'The price field has an invalid currency.',
            self::error(['price' => '19.99'], ['price' => [MoneyAmount::currency($currency)]]),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function dataFailsForInvalidGivenCurrencyProvider(): iterable
    {
        yield 'not a code' => ['EURO'];
        yield 'code with newline' => ["EUR\n"];
        yield 'empty' => [''];
        yield 'null' => [null];
        yield 'number' => [978];
        yield 'array' => [['EUR']];
        yield 'backed enum without Currencyable' => [TestExampleStatusEnum::EUR];
        yield 'object' => [new \stdClass()];
    }

    #[DataProvider('dataValidatesAmountByCurrencyFieldProvider')]
    public function testValidatesAmountByCurrencyField(mixed $currency, string $amount, ?string $error): void
    {
        $data = ['paid' => $amount, 'paid_currency' => $currency];

        $this->assertSame($error, self::error($data, ['paid' => [MoneyAmount::currencyField('paid_currency')]]));
        $this->assertSame($error, self::error($data, ['paid' => 'money:paid_currency']));
    }

    /**
     * @return iterable<string, array{mixed, string, ?string}>
     */
    public static function dataValidatesAmountByCurrencyFieldProvider(): iterable
    {
        $invalid = 'The paid field has an invalid currency.';

        yield 'EUR' => ['EUR', '19.99', null];
        yield 'EUR more decimal places' => ['EUR', '19.999', 'The paid field must have at most 2 decimal places in EUR.'];
        yield 'JPY' => ['JPY', '19.5', 'The paid field must be a whole number in JPY.'];
        yield 'BHD' => ['BHD', '19.999', null];
        yield 'lowercase code as Currency::of()' => ['bhd', '19.999', null];
        yield 'Currencyable' => [TestExampleCurrencyEnum::JPY, '1500', null];
        yield 'missing' => [null, '19.99', $invalid];
        yield 'empty' => ['', '19.99', $invalid];
        yield 'not a code' => ['EURO', '19.99', $invalid];
        yield 'code with newline' => ["EUR\n", '19.99', $invalid];
        yield 'number' => [978, '19.99', $invalid];
        yield 'array' => [['EUR'], '19.99', $invalid];
    }

    public function testReportsInvalidAmountBeforeCurrency(): void
    {
        $this->assertSame(
            'The paid field must be a number.',
            self::error(['paid' => 'abc'], ['paid' => 'money:paid_currency']),
        );
    }

    public function testResolvesCurrencyFieldInDotNotation(): void
    {
        $data = ['payment' => ['amount' => '1.234', 'currency' => 'EUR']];
        $error = 'The payment.amount field must have at most 2 decimal places in EUR.';

        $this->assertSame($error, self::error($data, ['payment.amount' => [MoneyAmount::currencyField('payment.currency')]]));
        $this->assertSame($error, self::error($data, ['payment.amount' => 'money:payment.currency']));
    }

    public function testResolvesCurrencyFieldWithWildcards(): void
    {
        $data = ['items' => [
            ['price' => '1.234', 'currency' => 'BHD'],
            ['price' => '1.234', 'currency' => 'EUR'],
            ['price' => '1500.5', 'currency' => 'JPY'],
            ['price' => '1500', 'currency' => 'JPY'],
            ['price' => '1', 'currency' => null],
        ]];
        $errors = [
            'items.1.price' => ['The items.1.price field must have at most 2 decimal places in EUR.'],
            'items.2.price' => ['The items.2.price field must be a whole number in JPY.'],
            'items.4.price' => ['The items.4.price field has an invalid currency.'],
        ];

        $this->assertSame($errors, Validator::make($data, ['items.*.price' => 'money:items.*.currency'])->errors()->toArray());
        $this->assertSame(
            $errors,
            Validator::make($data, ['items.*.price' => [MoneyAmount::currencyField('items.*.currency')]])->errors()->toArray(),
        );
    }

    public function testResolvesCurrencyFieldWithWildcardsInNestedArrays(): void
    {
        $data = ['orders' => [['items' => [['price' => '1.5', 'currency' => 'EUR'], ['price' => '1.5', 'currency' => 'JPY']]]]];
        $error = ['orders.0.items.1.price' => ['The orders.0.items.1.price field must be a whole number in JPY.']];

        $this->assertSame($error, Validator::make($data, ['orders.*.items.*.price' => 'money:orders.*.items.*.currency'])->errors()->toArray());
        $this->assertSame(
            $error,
            Validator::make($data, ['orders.*.items.*.price' => [MoneyAmount::currencyField('orders.*.items.*.currency')]])->errors()->toArray(),
        );
    }

    public function testStringRuleResolvesWildcardsByKeysInOrder(): void
    {
        $data = ['lines' => [['amount' => '1.5'], ['amount' => '1.5']], 'meta' => ['currencies' => ['EUR', 'JPY']]];

        $this->assertSame(
            ['lines.1.amount' => ['The lines.1.amount field must be a whole number in JPY.']],
            Validator::make($data, ['lines.*.amount' => 'money:meta.currencies.*'])->errors()->toArray(),
        );
    }

    public function testValidatesAmountInDefaultCurrency(): void
    {
        $this->app->make('config')->set('money.default_currency', 'JPY');

        $this->assertNull(self::error(['price' => '1500'], ['price' => [MoneyAmount::defaultCurrency()]]));
        $this->assertSame('The price field must be a whole number in JPY.', self::error(['price' => '1500.5'], ['price' => [MoneyAmount::defaultCurrency()]]));
        $this->assertSame('The price field must be a whole number in JPY.', self::error(['price' => '1500.5'], ['price' => 'money']));
    }

    public function testThrowsWithoutDefaultCurrency(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Currency must be given, because there is no default currency in the configuration (money.default_currency).');

        MoneyAmount::defaultCurrency();
    }

    public function testStringRuleReadsCurrencyAsCast(): void
    {
        // a lowercase parameter is a field, as in a cast definition
        $data = ['price' => '1.5', 'eur' => 'JPY'];

        $this->assertSame('The price field must be a whole number in JPY.', self::error($data, ['price' => 'money:eur']));
    }

    public function testUsesCustomMessageWithPlaceholders(): void
    {
        $this->assertSame(
            'At most 0 places in JPY for price.',
            self::error(['price' => '1.5'], ['price' => 'money:JPY'], ['price.money' => 'At most :precision places in :currency for :attribute.']),
        );
        // a custom message of the rule object is used as Laravel uses it, without the placeholders of the rule
        $this->assertSame(
            'Too many places for price.',
            self::error(['price' => '1.5'], ['price' => [MoneyAmount::currency('JPY')]], [
                'price.' . MoneyAmount::class => 'Too many places for :attribute.',
            ]),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('dataReplacesPlaceholdersOfCustomMessageForEveryFailureProvider')]
    public function testReplacesPlaceholdersOfCustomMessageForEveryFailure(array $data, string $rule, string $expected): void
    {
        // the value of an invalid currency from the input is not shown, the placeholders are empty
        $this->assertSame(
            $expected,
            self::error($data, ['price' => $rule], ['price.money' => 'In :currency max :precision for :attribute.']),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function dataReplacesPlaceholdersOfCustomMessageForEveryFailureProvider(): iterable
    {
        yield 'not a number, fixed currency' => [['price' => 'abc'], 'money:EUR', 'In EUR max 2 for price.'];
        yield 'not a number, currency field' => [['price' => 'abc', 'currency' => 'JPY'], 'money:currency', 'In JPY max 0 for price.'];
        yield 'missing currency' => [['price' => '1.5'], 'money:currency', 'In  max  for price.'];
        yield 'invalid currency' => [['price' => '1.5', 'currency' => 'EURO'], 'money:currency', 'In  max  for price.'];
        yield 'not a number, currency not a string' => [['price' => 'abc', 'currency' => ['EUR']], 'money:currency', 'In  max  for price.'];
    }

    public function testTranslatesMessagesToCzech(): void
    {
        $this->translator()->setLocale('cs');

        $this->assertSame('Pole price musí být číslo.', self::error(['price' => 'abc'], ['price' => 'money:EUR']));
        $this->assertSame('Pole price má neplatnou měnu.', self::error(['price' => '1'], ['price' => 'money:currency']));
        $this->assertSame('Pole price musí být v JPY celé číslo.', self::error(['price' => '1.5'], ['price' => 'money:JPY']));
        $this->assertSame(
            'Pole price může mít v EUR nejvýše 2 desetinná místa.',
            self::error(['price' => '1.234'], ['price' => [MoneyAmount::currency('EUR')]]),
        );
    }

    /**
     * An amount that passes the rule is accepted by Money::fromDecimal() without rounding, a string that fails
     * for its decimal places is rejected by Money::fromDecimal().
     */
    #[DataProvider('dataAgreesWithFromDecimalProvider')]
    public function testAgreesWithFromDecimal(int|float|string $amount, string $currency): void
    {
        $passes = Validator::make(['amount' => $amount], ['amount' => 'money:' . $currency])->passes();

        if ($passes) {
            $money = Money::fromDecimal($amount, $currency);
            $given = is_float($amount) ? FloatConverter::toDecimal($amount) : (string) $amount;
            $this->assertSame(0, bccomp($money->getDecimal(), ltrim($given, '+'), scale: 20), sprintf('%s is rounded', var_export($amount, return: true)));

            return;
        }

        try {
            Money::fromDecimal($amount, $currency);
        } catch (InvalidNumberException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->assertIsFloat($amount, sprintf('%s fails the rule, but is accepted by Money::fromDecimal()', var_export($amount, return: true)));
    }

    /**
     * @return iterable<string, array{int|float|string, string}>
     */
    public static function dataAgreesWithFromDecimalProvider(): iterable
    {
        $amounts = [
            '0', '-0', '+0', '0.0', '0.00', '0.000', '0.001', '0.010', '1', '-1', '+1', '01', '1.5', '1.50', '1.500', '1.505',
            '-1.505', '19.99', '19.9900', '19.9901', '1500.5', '99999999999999999999.99', '0.0000000000000001', '1e2', '1E2',
            '.5', '5.', ' 1', '1 ', "1\n", '1,5', '--1', '+-1', 'abc', '0x1A', '1_000',
            0, 1, -1, PHP_INT_MAX, PHP_INT_MIN,
            0.0, -0.0, 0.1, 0.01, 0.001, 1.5, 1.005, 19.99, 19.999, -19.99, 1500.5, 0.1 + 0.2, 1.0E+25, 1.0E-10, 12345678901234.56,
        ];

        foreach (['EUR', 'JPY', 'BHD'] as $currency) {
            foreach ($amounts as $amount) {
                yield sprintf('%s %s', var_export($amount, return: true), $currency) => [$amount, $currency];
            }
        }
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('dataReturnsFailureWithAllPlaceholdersProvider')]
    public function testReturnsFailureWithAllPlaceholders(string $currency, string $amount, array $expected): void
    {
        $this->assertSame($expected, MoneyAmount::currency($currency)->failure('price', $amount));
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function dataReturnsFailureWithAllPlaceholdersProvider(): iterable
    {
        yield 'not a number' => ['EUR', 'abc', [
            'key' => 'money::validation.amount',
            'number' => 0,
            'replace' => ['currency' => 'EUR', 'precision' => '2', 'value' => '', 'decimal' => '', 'other' => ''],
        ]];
        yield 'invalid currency' => ['EURO', '1', [
            'key' => 'money::validation.currency',
            'number' => 0,
            'replace' => ['currency' => '', 'precision' => '', 'value' => '', 'decimal' => '', 'other' => ''],
        ]];
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, mixed> $rules
     * @param array<string, string> $messages
     */
    private static function error(array $data, array $rules, array $messages = []): ?string
    {
        return Validator::make($data, $rules, $messages)->errors()->first() ?: null;
    }

    private function translator(): Translator
    {
        $translator = $this->app->make('translator');
        $this->assertInstanceOf(Translator::class, $translator);
        return $translator;
    }
}
