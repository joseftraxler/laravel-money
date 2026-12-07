<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Facades\Validator;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidRuleException;
use JosefTraxler\LaravelMoney\Facades\AmountParser as AmountParserFacade;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Examples\TestExampleModel;
use Tests\Stubs\FakeAmountParser;
use Tests\TestCase;

/**
 * The rule money with a locale reads a string in the format of the locale and writes a passed string back
 * to the validated data as its decimal.
 */
final class MoneyAmountLocaleTest extends TestCase
{
    private Contracts\AmountParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = AmountParserFacade::getFacadeRoot();
    }

    protected function tearDown(): void
    {
        $this->app->setLocale('en_US');
        $this->app->make('config')->set('money.default_currency', null);
        AmountParserFacade::swap($this->parser);

        parent::tearDown();
    }

    #[DataProvider('dataValidatesLocalizedAmountProvider')]
    public function testValidatesLocalizedAmount(mixed $amount, string $locale, string $currency, ?string $error, mixed $validated): void
    {
        $rules = [
            'string' => ['price' => sprintf('money:%s,locale:%s', $currency, $locale)],
            'object' => ['price' => [MoneyAmount::currency($currency)->locale($locale)]],
        ];

        foreach ($rules as $notation => $rule) {
            $validator = Validator::make(['price' => $amount], $rule);

            $this->assertSame($error, $validator->errors()->first() ?: null, $notation);
            // a failed amount is left as it is
            $this->assertSame($error === null ? $validated : $amount, $validator->getData()['price'], $notation);
        }
    }

    /**
     * @return iterable<string, array{mixed, string, string, ?string, mixed}>
     */
    public static function dataValidatesLocalizedAmountProvider(): iterable
    {
        $notNumber = 'The price field must be a number.';

        yield 'de' => ['1.234,50', 'de', 'EUR', null, '1234.50'];
        yield 'de without grouping' => ['1234,5', 'de', 'EUR', null, '1234.5'];
        yield 'de grouped thousands' => ['1.234', 'de', 'EUR', null, '1234'];
        yield 'de negative' => ['-1.234,50', 'de', 'EUR', null, '-1234.50'];
        yield 'de with the currency' => ['1.234,50 €', 'de', 'EUR', null, '1234.50'];
        yield 'de zeros beyond precision' => ['1.234,500', 'de', 'EUR', null, '1234.500'];
        yield 'de decimal notation is not a fallback' => ['1234.50', 'de', 'EUR', $notNumber, null];
        yield 'de more decimal places' => ['1.234,567', 'de', 'EUR', 'The price field must have at most 2 decimal places in EUR.', null];
        yield 'de JPY decimal' => ['12,5', 'de', 'JPY', 'The price field must be a whole number in JPY.', null];
        yield 'cs' => ['1 234,50', 'cs', 'EUR', null, '1234.50'];
        yield 'cs dot typed instead of the comma' => ['1234.50', 'cs', 'EUR', null, '1234.50'];
        yield 'cs ambiguous dot' => ['1.000', 'cs', 'EUR', $notNumber, null];
        yield 'en' => ['1,234.50', 'en', 'EUR', null, '1234.50'];
        yield 'text' => ['abc', 'de', 'EUR', $notNumber, null];
        yield 'array' => [['1,5'], 'de', 'EUR', $notNumber, null];
        yield 'integer' => [1234, 'de', 'EUR', null, 1234];
        yield 'float' => [1234.5, 'de', 'EUR', null, 1234.5];
        yield 'float with more decimal places' => [12.345, 'de', 'EUR', 'The price field must have at most 2 decimal places in EUR.', null];
        $money = Money::EUR('1234.50');
        yield 'money' => [$money, 'de', 'EUR', null, $money];
        yield 'money in another currency' => [Money::USD('1'), 'de', 'EUR', 'The price field has an invalid currency.', null];
    }

    public function testReturnsDecimalInValidatedData(): void
    {
        $validator = Validator::make(
            ['items' => [['name' => 'Chair', 'price' => '1.234,50'], ['name' => 'Table', 'price' => '99,9']]],
            [
                'items' => ['required', 'array'],
                'items.*.name' => ['required', 'string'],
                'items.*.price' => ['required', MoneyAmount::currency('EUR')->gt(0)->locale('de')],
            ],
        );

        $this->assertSame(
            ['items' => [['name' => 'Chair', 'price' => '1234.50'], ['name' => 'Table', 'price' => '99.9']]],
            $validator->validated(),
        );
    }

    /**
     * The example of the issue: the validated items go to the money casts as they are.
     */
    public function testValidatedDataGoToMoneyCasts(): void
    {
        $validated = Validator::make(
            ['items' => [['price_eur' => '1.234,50'], ['price_eur' => '10']]],
            ['items' => ['required', 'array'], 'items.*.price_eur' => ['required', 'money:EUR,gt:0,locale:de']],
        )->validated();

        $this->assertIsArray($validated['items']);
        $items = collect($validated['items'])->map(static fn (array $item): TestExampleModel => new TestExampleModel($item));

        $this->assertEquals(Money::EUR('1244.50'), $items->sumMoney('price_eur'));
    }

    #[TestWith(['money:EUR,locale'])]
    #[TestWith(['money:EUR,locale:'])]
    #[TestWith(['object'])]
    public function testReadsAmountInLocaleOfApplication(string $rule): void
    {
        $this->app->setLocale('cs_CZ');
        $rules = ['price' => $rule === 'object' ? [MoneyAmount::currency('EUR')->locale()] : $rule];

        $this->assertSame(['price' => '1234.50'], Validator::make(['price' => '1 234,50'], $rules)->validated());
        $this->assertTrue(Validator::make(['price' => '1,234.50'], $rules)->fails());
    }

    public function testReadsLocaleWhenValidated(): void
    {
        $rule = MoneyAmount::currency('EUR')->locale();
        $this->app->setLocale('de_DE');

        $this->assertSame(['price' => '1234.50'], Validator::make(['price' => '1.234,50'], ['price' => [$rule]])->validated());
    }

    #[TestWith(['money:locale:de'])]
    #[TestWith(['money:gt:0,locale:de'])]
    #[TestWith(['money:gt:0,locale'])]
    public function testLocaleIsNotCurrencyField(string $rule): void
    {
        $this->app->make('config')->set('money.default_currency', 'EUR');
        $this->app->setLocale('de');

        $this->assertSame(['price' => '1234.50'], Validator::make(['price' => '1.234,50'], ['price' => $rule])->validated());
    }

    /**
     * "locale" without a code as the first parameter is the field of the currency, as before the locale was added.
     */
    public function testFirstParameterLocaleIsCurrencyField(): void
    {
        $this->assertSame(
            'The price field must be a whole number in JPY.',
            Validator::make(['price' => '1.5', 'locale' => 'JPY'], ['price' => 'money:locale'])->errors()->first(),
        );
        $this->assertSame(
            ['price' => '1234'],
            Validator::make(['price' => '1.234', 'locale' => 'JPY'], ['price' => 'money:locale,locale:de'])->safe()->only('price'),
        );
    }

    public function testCombinesLocaleWithCurrencyFieldAndComparisons(): void
    {
        $rules = ['price' => 'money:currency,locale:de,gt:0,max:2000'];

        $this->assertSame(
            ['price' => '1234'],
            Validator::make(['price' => '1.234', 'currency' => 'JPY'], $rules)->safe()->only('price'),
        );
        $this->assertSame(
            'The price field must not be greater than ¥2,000.',
            Validator::make(['price' => '2.001', 'currency' => 'JPY'], $rules)->errors()->first(),
        );
    }

    public function testFailsWithoutCurrency(): void
    {
        $this->assertSame(
            'The price field has an invalid currency.',
            Validator::make(['price' => '1.234,50'], ['price' => 'money:currency,locale:de'])->errors()->first(),
        );
        $this->assertSame(
            'The price field has an invalid currency.',
            Validator::make(['price' => 'abc'], ['price' => [MoneyAmount::currencyField('currency')->locale('de')]])->errors()->first(),
        );
    }

    public function testDoesNotWriteBackFailedAmount(): void
    {
        $validator = Validator::make(['price' => '1.234,50'], ['price' => 'money:EUR,locale:de,lt:1000']);

        $this->assertSame('The price field must be less than €1,000.00.', $validator->errors()->first());
        $this->assertSame(['price' => '1.234,50'], $validator->getData());
    }

    public function testValidatesWithoutValidator(): void
    {
        $rule = MoneyAmount::currency('EUR')->locale('de');

        $this->assertNull($rule->failure('price', '1.234,50'));
        $this->assertSame('money::validation.amount', $rule->failure('price', '1234.50')['key'] ?? null);
    }

    public function testWritesBackKeyWithDotOnlyInStringNotation(): void
    {
        $data = ['price.eur' => '1.234,50'];

        $this->assertSame(['price.eur' => '1234.50'], Validator::make($data, ['price\\.eur' => 'money:EUR,locale:de'])->validated());
        // a rule object gets the name "price.eur", which does not address the key with the dot in the data
        $this->assertSame(
            $data,
            Validator::make($data, ['price\\.eur' => [MoneyAmount::currency('EUR')->locale('de')]])->validated(),
        );
    }

    public function testPassesRepeatedValidation(): void
    {
        $validator = Validator::make(['price' => '1.500'], ['price' => 'money:EUR,locale:de']);

        $this->assertTrue($validator->passes());
        // the written back decimal is not read as 1.5 in de again
        $this->assertTrue($validator->passes());
        $this->assertSame(['price' => '1500'], $validator->validated());
    }

    public function testKeepsDataWithoutLocale(): void
    {
        $validator = Validator::make(['price' => '+19.990'], ['price' => 'money:EUR']);

        $this->assertSame(['price' => '+19.990'], $validator->validated());
    }

    /**
     * @param array<string, mixed> $rules
     */
    #[DataProvider('dataReadsFieldBoundInLocaleProvider')]
    public function testReadsFieldBoundInLocale(array $rules, string $total): void
    {
        $data = ['total' => '1.234,50', 'paid' => '1.000'];

        $this->assertEquals(['total' => $total, 'paid' => '1000'], Validator::make($data, $rules)->validated());
        $this->assertSame(
            'The paid field must be less than or equal to €1,234.50.',
            Validator::make([...$data, 'paid' => '1.234,51'], $rules)->errors()->first(),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function dataReadsFieldBoundInLocaleProvider(): iterable
    {
        yield 'bound validated first' => [['total' => 'money:EUR,locale:de', 'paid' => 'money:EUR,locale:de,lte:total'], '1234.50'];
        yield 'bound validated last' => [['paid' => 'money:EUR,locale:de,lte:total', 'total' => 'money:EUR,locale:de'], '1234.50'];
        yield 'object bound validated first' => [[
            'total' => [MoneyAmount::currency('EUR')->locale('de')],
            'paid' => [MoneyAmount::currency('EUR')->locale('de')->lte(MoneyAmount::field('total'))],
        ], '1234.50'];
        yield 'object bound validated last' => [[
            'paid' => [MoneyAmount::currency('EUR')->locale('de')->lte(MoneyAmount::field('total'))],
            'total' => [MoneyAmount::currency('EUR')->locale('de')],
        ], '1234.50'];
        // the field is read in the locale of the rule, but not written back without the rule
        yield 'bound without the rule' => [['paid' => 'money:EUR,locale:de,lte:total', 'total' => 'required'], '1.234,50'];
    }

    /**
     * "1,500" in de is 1.5, written back as "1.500", which is not read as 1500 by the comparison.
     *
     * @param array<string, string> $rules
     */
    #[TestWith([['total' => 'money:EUR,locale:de', 'paid' => 'money:EUR,locale:de,lte:total']])]
    #[TestWith([['paid' => 'money:EUR,locale:de,lte:total', 'total' => 'money:EUR,locale:de']])]
    public function testReadsWrittenBackBoundAsDecimal(array $rules): void
    {
        $validator = Validator::make(['total' => '1,500', 'paid' => '2'], $rules);

        $this->assertSame('The paid field must be less than or equal to €1.50.', $validator->errors()->first());
        $this->assertSame(['total' => '1.500', 'paid' => '2'], $validator->getData());
    }

    /**
     * A bound written back before another field of the same validator is still read as a decimal.
     */
    public function testKeepsWrittenBackBoundAfterWritingBackAnotherField(): void
    {
        $validator = Validator::make(['total' => '1,500', 'tip' => '1', 'paid' => '2'], [
            'total' => 'money:EUR,locale:de',
            'tip' => 'money:EUR,locale:de',
            'paid' => 'money:EUR,locale:de,lte:total',
        ]);

        $this->assertSame('The paid field must be less than or equal to €1.50.', $validator->errors()->first());
    }

    public function testReadsFieldBoundsWithWildcardsInLocale(): void
    {
        $data = ['items' => [['price' => '1.000', 'paid' => '999,99'], ['price' => '10', 'paid' => '10,01']]];

        $this->assertSame(
            ['items.1.paid' => ['The items.1.paid field must be less than or equal to €10.00.']],
            Validator::make($data, [
                'items.*.price' => 'money:EUR,locale:de',
                'items.*.paid' => 'money:EUR,locale:de,lte:items.*.price',
            ])->errors()->toArray(),
        );
    }

    public function testReadsAmountByBoundParser(): void
    {
        $parser = new FakeAmountParser('12.30');
        AmountParserFacade::swap($parser);

        $this->assertSame(['price' => '12.30'], Validator::make(['price' => 'twelve thirty'], ['price' => 'money:EUR,locale:cs'])->validated());
        $this->assertSame([['twelve thirty', Currency::of('EUR'), 'cs']], $parser->calls);
    }

    #[TestWith(['1e2'])]
    #[TestWith(['abc'])]
    public function testFailsForInvalidDecimalOfBoundParser(string $decimal): void
    {
        AmountParserFacade::swap(new FakeAmountParser($decimal));

        $this->assertSame(
            'The price field must be a number.',
            Validator::make(['price' => '100'], ['price' => 'money:EUR,locale:cs'])->errors()->first(),
        );
    }

    /**
     * The amount is read again with a higher precision only to report its decimal places, an amount read so without
     * digits beyond the precision of the currency is not an amount.
     */
    public function testFailsForAmountReadOnlyWithHigherPrecisionWithinPrecision(): void
    {
        AmountParserFacade::swap(new class () implements Contracts\AmountParser {
            public function parse(string $amount, Contracts\Currency $currency, string $locale): string
            {
                return $currency->getPrecision() > 2
                    ? '12.30'
                    : throw InvalidNumberException::becauseAmountIsNotInLocaleFormat($amount, $locale);
            }
        });

        $this->assertSame(
            'The price field must be a number.',
            Validator::make(['price' => '12,30'], ['price' => 'money:EUR,locale:cs'])->errors()->first(),
        );
    }

    public function testThrowsForUnknownParameterNamedAsLocale(): void
    {
        $this->expectException(InvalidRuleException::class);
        $this->expectExceptionMessage(
            'Money validation rule accepts the comparisons gt, gte, lt, lte, min and max as "name:value"'
                . ' and the locale as "locale" or "locale:code", "locales:de" given.',
        );

        Validator::make(['price' => '1'], ['price' => 'money:EUR,locales:de'])->passes();
    }
}
