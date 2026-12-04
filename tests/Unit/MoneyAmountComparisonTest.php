<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\Translator;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidRuleException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class MoneyAmountComparisonTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->app->make('config')->set('money.default_currency', null);
        $this->app->setLocale('en_US');
        $translator = $this->app->make('translator');
        $this->assertInstanceOf(Translator::class, $translator);
        $translator->setLocale('en');

        parent::tearDown();
    }

    /**
     * @param \Closure(MoneyAmount): MoneyAmount $comparisons
     */
    #[DataProvider('dataComparesAmountWithBoundsProvider')]
    public function testComparesAmountWithBounds(mixed $amount, string $rule, \Closure $comparisons, ?string $error): void
    {
        $this->assertSame($error, self::error(['price' => $amount], ['price' => 'money:EUR,' . $rule]));
        $this->assertSame($error, self::error(['price' => $amount], ['price' => [$comparisons(MoneyAmount::currency('EUR'))]]));
    }

    /**
     * @return iterable<string, array{mixed, string, \Closure(MoneyAmount): MoneyAmount, ?string}>
     */
    public static function dataComparesAmountWithBoundsProvider(): iterable
    {
        $gt = static fn (MoneyAmount $rule): MoneyAmount => $rule->gt(0);
        yield 'gt fails' => ['0', 'gt:0', $gt, 'The price field must be greater than €0.00.'];
        yield 'gt fails for negative' => ['-0.01', 'gt:0', $gt, 'The price field must be greater than €0.00.'];
        yield 'gt passes' => ['0.01', 'gt:0', $gt, null];

        $gte = static fn (MoneyAmount $rule): MoneyAmount => $rule->gte('0.01');
        yield 'gte fails' => ['0', 'gte:0.01', $gte, 'The price field must be greater than or equal to €0.01.'];
        yield 'gte passes on bound' => ['0.01', 'gte:0.01', $gte, null];

        $lt = static fn (MoneyAmount $rule): MoneyAmount => $rule->lt(100);
        yield 'lt fails on bound' => ['100', 'lt:100', $lt, 'The price field must be less than €100.00.'];
        yield 'lt passes' => ['99.99', 'lt:100', $lt, null];

        $lte = static fn (MoneyAmount $rule): MoneyAmount => $rule->lte('100');
        yield 'lte fails' => ['100.01', 'lte:100', $lte, 'The price field must be less than or equal to €100.00.'];
        yield 'lte passes on bound' => ['100.00', 'lte:100', $lte, null];

        $min = static fn (MoneyAmount $rule): MoneyAmount => $rule->min(1);
        yield 'min fails' => ['0.99', 'min:1', $min, 'The price field must be at least €1.00.'];
        yield 'min passes on bound' => ['1', 'min:1', $min, null];

        // a size rule of Laravel without numeric would compare the length of "1000" (4 characters)
        $max = static fn (MoneyAmount $rule): MoneyAmount => $rule->max(100);
        yield 'max fails' => ['1000', 'max:100', $max, 'The price field must not be greater than €100.00.'];
        yield 'max passes on bound' => ['100', 'max:100', $max, null];

        $negative = static fn (MoneyAmount $rule): MoneyAmount => $rule->gte(-10);
        yield 'negative bound' => ['-10.01', 'gte:-10', $negative, 'The price field must be greater than or equal to -€10.00.'];

        $finer = static fn (MoneyAmount $rule): MoneyAmount => $rule->gt('0.001');
        yield 'bound with more decimal places fails' => ['0', 'gt:0.001', $finer, 'The price field must be greater than €0.001.'];
        yield 'bound with more decimal places passes' => ['0.01', 'gt:0.001', $finer, null];

        $plus = static fn (MoneyAmount $rule): MoneyAmount => $rule->gt('+0');
        yield 'bound with plus sign' => ['0', 'gt:+0', $plus, 'The price field must be greater than €0.00.'];

        $range = static fn (MoneyAmount $rule): MoneyAmount => $rule->gt(0)->max(100);
        yield 'first failed comparison' => ['0', 'gt:0,max:100', $range, 'The price field must be greater than €0.00.'];
        yield 'second failed comparison' => ['100.01', 'gt:0,max:100', $range, 'The price field must not be greater than €100.00.'];
        yield 'within range' => ['50', 'gt:0,max:100', $range, null];
        yield 'float within range' => [99.99, 'gt:0,max:100', $range, null];
        yield 'integer out of range' => [101, 'gt:0,max:100', $range, 'The price field must not be greater than €100.00.'];

        yield 'money within range' => [Money::EUR('50'), 'gt:0,max:100', $range, null];
        yield 'money out of range' => [Money::EUR('100.01'), 'gt:0,max:100', $range, 'The price field must not be greater than €100.00.'];

        yield 'decimal places before comparison' => ['0.001', 'gt:0', $gt, 'The price field must have at most 2 decimal places in EUR.'];
        yield 'number before comparison' => ['abc', 'gt:0', $gt, 'The price field must be a number.'];
    }

    public function testUsesFloatBoundWithFifteenSignificantDigits(): void
    {
        $this->assertNull(self::error(['price' => '0.3'], ['price' => [MoneyAmount::currency('EUR')->lte(0.1 + 0.2)]]));
        $this->assertSame(
            'The price field must be less than or equal to €0.30.',
            self::error(['price' => '0.31'], ['price' => [MoneyAmount::currency('EUR')->lte(0.1 + 0.2)]]),
        );
    }

    public function testComparesWithMoney(): void
    {
        $rules = ['price' => [MoneyAmount::currency('EUR')->max(Money::EUR('100'))]];

        $this->assertNull(self::error(['price' => '100'], $rules));
        $this->assertSame('The price field must not be greater than €100.00.', self::error(['price' => '100.01'], $rules));
    }

    public function testFailsForMoneyInAnotherCurrency(): void
    {
        $rules = ['price' => [MoneyAmount::currencyField('currency')->max(Money::EUR('100'))]];

        $this->assertNull(self::error(['price' => '100', 'currency' => 'EUR'], $rules));
        $this->assertSame('The price field has an invalid currency.', self::error(['price' => '1', 'currency' => 'USD'], $rules));
    }

    public function testCallsCallbackOfBoundOncePerValidation(): void
    {
        $calls = 0;
        $rule = MoneyAmount::currency('EUR')->max(function () use (&$calls): string {
            $calls++;
            return '100';
        });

        $this->assertSame(
            'The price field must not be greater than €100.00.',
            self::error(['price' => '101'], ['price' => [$rule]]),
        );
        $this->assertSame(1, $calls);
        $this->assertNull(self::error(['price' => '100'], ['price' => [$rule]]));
        $this->assertSame(2, $calls);
    }

    public function testComparesWithBoundOfCallback(): void
    {
        $rule = MoneyAmount::currencyField('currency')->lte(fn (Money $money): Money|string => match ($money->getCurrency()->getCode()) {
            'JPY' => '100000',
            default => Money::fromDecimal('1000', $money->getCurrency()),
        });

        $this->assertNull(self::error(['price' => '100000', 'currency' => 'JPY'], ['price' => [$rule]]));
        $this->assertSame(
            'The price field must be less than or equal to ¥100,000.',
            self::error(['price' => '100001', 'currency' => 'JPY'], ['price' => [$rule]]),
        );
        $this->assertSame(
            'The price field must be less than or equal to €1,000.00.',
            self::error(['price' => '1000.01', 'currency' => 'EUR'], ['price' => [$rule]]),
        );
    }

    /**
     * A callback may return the state of another field in Filament, so its result is input.
     */
    #[DataProvider('dataFailsForInvalidBoundOfCallbackProvider')]
    public function testFailsForInvalidBoundOfCallback(mixed $bound): void
    {
        $this->assertSame(
            'The price field cannot be compared with an invalid limit.',
            self::error(['price' => '1'], ['price' => [MoneyAmount::currency('EUR')->gt(fn (): mixed => $bound)]]),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function dataFailsForInvalidBoundOfCallbackProvider(): iterable
    {
        yield 'not a number' => ['abc'];
        yield 'exponent' => ['1e2'];
        yield 'INF' => [INF];
        yield 'array' => [[1]];
        yield 'boolean' => [true];
    }

    #[TestWith([null])]
    #[TestWith([''])]
    public function testSkipsComparisonForEmptyBoundOfCallback(?string $bound): void
    {
        $this->assertNull(self::error(['price' => '1'], ['price' => [MoneyAmount::currency('EUR')->gt(fn (): ?string => $bound)]]));
    }

    public function testPassesMoneyAndDataToCallback(): void
    {
        $rule = MoneyAmount::currency('EUR')->lte(function (Money $money, array $data): mixed {
            $this->assertEquals(Money::EUR('101'), $money);
            return $data['limit'];
        });

        $this->assertSame(
            'The price field must be less than or equal to €100.00.',
            self::error(['price' => '101', 'limit' => '100'], ['price' => [$rule]]),
        );
    }

    #[TestWith(['abc'])]
    #[TestWith(['1e2'])]
    #[TestWith([''])]
    #[TestWith([NAN])]
    public function testThrowsForInvalidBound(string|float $bound): void
    {
        $this->expectException(InvalidNumberException::class);

        MoneyAmount::currency('EUR')->gt($bound);
    }

    #[TestWith(['money:EUR,foo:1', 'foo:1'])]
    #[TestWith(['money:EUR,100', '100'])]
    #[TestWith(['money:EUR,gt', 'gt'])]
    #[TestWith(['money:EUR,max:', 'max:'])]
    #[TestWith(['money:EUR,GT:1', 'GT:1'])]
    #[TestWith(['money:EUR,between:1', 'between:1'])]
    public function testThrowsForUnknownComparison(string $rule, string $comparison): void
    {
        $this->expectException(InvalidRuleException::class);
        $this->expectExceptionMessage(sprintf('"%s" given', $comparison));

        Validator::make(['price' => '1'], ['price' => $rule])->passes();
    }

    public function testParsesStringRuleInPipeNotation(): void
    {
        $this->assertSame('The price field must be greater than €0.00.', self::error(['price' => '0'], ['price' => 'required|money:EUR,gt:0']));
    }

    public function testComparesAmountInCurrencyOfField(): void
    {
        $rules = ['price' => 'money:currency,gte:0.01'];

        $this->assertSame(
            'The price field must be greater than or equal to ¥0.01.',
            self::error(['price' => '0', 'currency' => 'JPY'], $rules),
        );
        $this->assertNull(self::error(['price' => '1', 'currency' => 'JPY'], $rules));
    }

    public function testComparesAmountInDefaultCurrency(): void
    {
        $this->app->make('config')->set('money.default_currency', 'JPY');

        $this->assertSame('The price field must be greater than ¥0.', self::error(['price' => '0'], ['price' => 'money:gt:0']));
        $this->assertSame(
            'The price field must not be greater than ¥100.',
            self::error(['price' => '101'], ['price' => 'money:gt:0,max:100']),
        );
        $this->assertSame(
            'The price field must be greater than ¥0.',
            self::error(['price' => '0'], ['price' => [MoneyAmount::defaultCurrency()->gt(0)]]),
        );
    }

    public function testComparesWithWildcards(): void
    {
        $data = ['items' => [
            ['price' => '0', 'currency' => 'EUR'],
            ['price' => '10', 'currency' => 'JPY'],
            ['price' => '1.5', 'currency' => 'JPY'],
        ]];
        $errors = [
            'items.0.price' => ['The items.0.price field must be greater than €0.00.'],
            'items.2.price' => ['The items.2.price field must be a whole number in JPY.'],
        ];

        $this->assertSame($errors, Validator::make($data, ['items.*.price' => 'money:items.*.currency,gt:0'])->errors()->toArray());
        $this->assertSame(
            $errors,
            Validator::make($data, ['items.*.price' => [MoneyAmount::currencyField('items.*.currency')->gt(0)]])->errors()->toArray(),
        );
    }

    /**
     * The trap described in the documentation: a size rule of Laravel without numeric compares the length.
     */
    public function testSizeRuleOfLaravelWithoutNumericComparesLength(): void
    {
        $this->assertNull(self::error(['price' => '1000'], ['price' => ['money:EUR', 'max:4']]));
        $this->assertSame(
            'The price field must not be greater than 3 characters.',
            self::error(['price' => '1.50'], ['price' => [MoneyAmount::currency('EUR'), 'max:3']]),
        );
        $this->assertNull(self::error(['price' => '1000'], ['price' => ['string', 'max:20', 'money:EUR,max:10000']]));
    }

    /**
     * @param list<mixed> $rules
     */
    #[DataProvider('dataSizeRuleOfLaravelWithNumericComparesValueProvider')]
    public function testSizeRuleOfLaravelWithNumericComparesValue(array $rules): void
    {
        $this->assertSame('The price field must not be greater than 100.', self::error(['price' => '1000'], ['price' => $rules]));
    }

    /**
     * @return iterable<string, array{list<mixed>}>
     */
    public static function dataSizeRuleOfLaravelWithNumericComparesValueProvider(): iterable
    {
        yield 'string rule' => [['money:EUR', 'numeric', 'max:100']];
        yield 'object' => [[MoneyAmount::currency('EUR'), 'numeric', 'max:100']];
        yield 'integer' => [['money:EUR', 'integer', 'max:100']];
    }

    public function testUsesCustomMessageWithBound(): void
    {
        $messages = ['price.money' => ':attribute: :decimal :currency at most (:precision places), i.e. :value.'];

        $this->assertSame(
            'price: 100 EUR at most (2 places), i.e. €100.00.',
            self::error(['price' => '101'], ['price' => 'money:EUR,max:100'], $messages),
        );
        $this->assertSame(
            'price:  EUR at most (2 places), i.e. .',
            self::error(['price' => '1.001'], ['price' => 'money:EUR,max:100'], $messages),
        );
        // the placeholders of each failed field
        $data = ['items' => [['price' => '101', 'currency' => 'EUR'], ['price' => '1000001', 'currency' => 'JPY']]];
        $this->assertSame(
            ['items.0.price' => ['At most €100.00 (100).'], 'items.1.price' => ['At most ¥1,000,000 (1000000).']],
            Validator::make(
                $data,
                ['items.*.price' => 'money:items.*.currency,max:1000000,lte:100'],
                ['items.*.price.money' => 'At most :value (:decimal).'],
            )->errors()->toArray(),
        );
    }

    public function testPassesDecimalOfBoundToTranslationOfRuleObject(): void
    {
        $translator = $this->app->make('translator');
        $this->assertInstanceOf(Translator::class, $translator);
        $translator->addLines(['validation.max' => 'Max :decimal :currency for :attribute.'], 'xx', 'money');
        $translator->setLocale('xx');

        $this->assertSame('Max 100 EUR for price.', self::error(['price' => '101'], ['price' => [MoneyAmount::currency('EUR')->max(100)]]));
    }

    /**
     * @param array{string, string} $bound the bound and the currency
     */
    #[DataProvider('dataFormatsBoundForLocaleProvider')]
    public function testFormatsBoundForLocale(string $locale, string $amount, array $bound, string $expected): void
    {
        $translator = $this->app->make('translator');
        $this->assertInstanceOf(Translator::class, $translator);
        $translator->setLocale($locale);
        $this->app->setLocale($locale);

        $this->assertSame($expected, self::error(['price' => $amount], ['price' => sprintf('money:%s,max:%s', $bound[1], $bound[0])]));
        $this->assertSame(
            $expected,
            self::error(['price' => $amount, 'currency' => $bound[1]], ['price' => [MoneyAmount::currencyField('currency')->max(fn (): string => $bound[0])]]),
        );
    }

    /**
     * @return iterable<string, array{string, string, array{string, string}, string}>
     */
    public static function dataFormatsBoundForLocaleProvider(): iterable
    {
        yield 'en' => ['en', '1001', ['1000', 'EUR'], 'The price field must not be greater than €1,000.00.'];
        yield 'en USD' => ['en', '1001', ['1000', 'USD'], 'The price field must not be greater than $1,000.00.'];
        yield 'cs' => ['cs', '1001', ['1000', 'EUR'], "Pole price nesmí být větší než 1\u{00A0}000,00\u{00A0}€."];
        yield 'more decimal places' => ['en', '0.01', ['0.001', 'EUR'], 'The price field must not be greater than €0.001.'];
        yield 'more decimal places in cs' => ['cs', '0.01', ['0.001', 'EUR'], "Pole price nesmí být větší než 0,001\u{00A0}€."];
        yield 'zeros beyond precision' => ['en', '1.01', ['1.000', 'EUR'], 'The price field must not be greater than €1.00.'];
        yield 'JPY' => ['en', '1000001', ['1000000', 'JPY'], 'The price field must not be greater than ¥1,000,000.'];
        yield 'JPY with decimal places' => ['en', '1', ['0.5', 'JPY'], 'The price field must not be greater than ¥0.5.'];
        yield 'negative' => ['en', '-9', ['-10', 'EUR'], 'The price field must not be greater than -€10.00.'];
        yield 'large' => [
            'en',
            '12345678901234567.90',
            ['12345678901234567.89', 'EUR'],
            'The price field must not be greater than €12,345,678,901,234,567.89.',
        ];
    }

    /**
     * @param \Closure(): MoneyAmount $rule
     * @param array<string, mixed> $expected
     */
    #[DataProvider('dataReturnsFailedComparisonWithAllPlaceholdersProvider')]
    public function testReturnsFailedComparisonWithAllPlaceholders(\Closure $rule, array $expected): void
    {
        $this->assertSame($expected, $rule()->failure('price', '5'));
    }

    /**
     * @return iterable<string, array{\Closure(): MoneyAmount, array<string, mixed>}>
     */
    public static function dataReturnsFailedComparisonWithAllPlaceholdersProvider(): iterable
    {
        $replace = ['currency' => 'EUR', 'precision' => '2', 'value' => '', 'decimal' => '', 'other' => ''];

        yield 'failed comparison with a plus sign' => [
            static fn (): MoneyAmount => MoneyAmount::currency('EUR')->gt('+5'),
            [
                'key' => 'money::validation.gt',
                'number' => 0,
                'replace' => [...$replace, 'value' => '€5.00', 'decimal' => '5'],
            ],
        ];
        yield 'missing field' => [
            static fn (): MoneyAmount => MoneyAmount::currency('EUR')->gt(MoneyAmount::field('limit')),
            [
                'key' => 'money::validation.comparison_invalid',
                'number' => 0,
                'replace' => [...$replace, 'other' => 'limit'],
            ],
        ];
        yield 'field with a colon' => [
            static fn (): MoneyAmount => MoneyAmount::fromParameters(['EUR', 'gt:1:2']),
            [
                'key' => 'money::validation.comparison_invalid',
                'number' => 0,
                'replace' => [...$replace, 'other' => '1:2'],
            ],
        ];
        yield 'invalid bound of callback' => [
            static fn (): MoneyAmount => MoneyAmount::currency('EUR')->gt(static fn (): string => 'abc'),
            [
                'key' => 'money::validation.bound_invalid',
                'number' => 0,
                'replace' => $replace,
            ],
        ];
        yield 'money in another currency' => [
            static fn (): MoneyAmount => MoneyAmount::currency('EUR')->gt(Money::USD('1')),
            [
                'key' => 'money::validation.currency',
                'number' => 0,
                'replace' => $replace,
            ],
        ];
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
}
