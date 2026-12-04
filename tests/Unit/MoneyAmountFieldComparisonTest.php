<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\Translator;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidRuleException;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Rules\FieldReference;
use JosefTraxler\LaravelMoney\Rules\MoneyAmount;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class MoneyAmountFieldComparisonTest extends TestCase
{
    protected function tearDown(): void
    {
        $translator = $this->app->make('translator');
        $this->assertInstanceOf(Translator::class, $translator);
        $translator->setLocale('en');

        parent::tearDown();
    }

    #[DataProvider('dataComparesWithAnotherFieldProvider')]
    public function testComparesWithAnotherField(string $comparison, mixed $amount, mixed $other, ?string $error): void
    {
        $data = ['price' => $amount, 'limit' => $other];

        $this->assertSame($error, self::error($data, ['price' => sprintf('money:EUR,%s:limit', $comparison)]));
        $this->assertSame($error, self::error($data, ['price' => [MoneyAmount::currency('EUR')->{$comparison}(MoneyAmount::field('limit'))]]));
    }

    /**
     * @return iterable<string, array{string, mixed, mixed, ?string}>
     */
    public static function dataComparesWithAnotherFieldProvider(): iterable
    {
        yield 'gt fails' => ['gt', '100', '100', 'The price field must be greater than €100.00.'];
        yield 'gt passes' => ['gt', '100.01', '100', null];
        yield 'gte fails' => ['gte', '99.99', '100', 'The price field must be greater than or equal to €100.00.'];
        yield 'gte passes' => ['gte', '100', '100.00', null];
        yield 'lt fails' => ['lt', '100', '100', 'The price field must be less than €100.00.'];
        yield 'lt passes' => ['lt', '99.99', '100', null];
        yield 'lte fails' => ['lte', '100.01', '100', 'The price field must be less than or equal to €100.00.'];
        yield 'lte passes' => ['lte', '100', '100', null];
        yield 'min fails' => ['min', '0.99', '1', 'The price field must be at least €1.00.'];
        yield 'max fails' => ['max', '1000', '100', 'The price field must not be greater than €100.00.'];
        yield 'max passes' => ['max', '100', '100', null];
        yield 'integer' => ['max', 101, 100, 'The price field must not be greater than €100.00.'];
        yield 'float' => ['max', 100.01, 100.0, 'The price field must not be greater than €100.00.'];
        yield 'float with a binary error' => ['gte', '0.3', 0.1 + 0.2, null];
        yield 'negative' => ['gte', '-10.01', '-10', 'The price field must be greater than or equal to -€10.00.'];
        yield 'null other field skips' => ['max', '1000', null, null];
        yield 'empty other field skips' => ['max', '1000', '', null];
        yield 'invalid other field' => ['max', '1', 'abc', 'The price field cannot be compared with limit.'];
        yield 'other field with exponent' => ['max', '1', '1e2', 'The price field cannot be compared with limit.'];
        yield 'other field with more decimal places' => ['max', '1', '100.001', 'The price field cannot be compared with limit.'];
        yield 'other field as array' => ['max', '1', ['100'], 'The price field cannot be compared with limit.'];
        yield 'money' => ['max', Money::EUR('100.01'), Money::EUR('100'), 'The price field must not be greater than €100.00.'];
        yield 'money other field' => ['max', '100', Money::EUR('100'), null];
        yield 'money other field in another currency' => ['max', '1', Money::USD('100'), 'The price field cannot be compared with limit.'];
        yield 'invalid amount first' => ['max', 'abc', 'abc', 'The price field must be a number.'];
    }

    public function testFailsForMissingField(): void
    {
        // e.g. a typo in the name of the field does not turn the comparison off
        $data = ['price' => '1000', 'limit' => '100'];

        $this->assertSame('The price field cannot be compared with limt.', self::error($data, ['price' => 'money:EUR,max:limt']));
        $this->assertSame(
            'The price field cannot be compared with limt.',
            self::error($data, ['price' => [MoneyAmount::currency('EUR')->max(MoneyAmount::field('limt'))]]),
        );
        $this->assertSame(
            'The items.0.price field cannot be compared with items.0.limit.',
            self::error(['items' => [['price' => '1']]], ['items.*.price' => 'money:EUR,max:items.*.limit']),
        );
    }

    public function testChecksTheComparisonsAfterAnEmptyField(): void
    {
        $data = ['price' => '150', 'limit' => ''];

        $this->assertSame(
            'The price field must not be greater than €100.00.',
            self::error($data, ['price' => 'money:EUR,gt:limit,max:100']),
        );
        $this->assertSame(
            'The price field must not be greater than €100.00.',
            self::error($data, ['price' => [MoneyAmount::currency('EUR')->gt(MoneyAmount::field('limit'))->max(100)]]),
        );
    }

    #[TestWith(['max:1e4'])]
    #[TestWith(['max:1E4'])]
    #[TestWith(['gt:.5'])]
    #[TestWith(['gt:10.'])]
    #[TestWith(['lte: 1'])]
    #[TestWith(['lte:1 '])]
    public function testThrowsForNumberNotInDecimalNotation(string $comparison): void
    {
        $this->expectException(InvalidRuleException::class);
        $this->expectExceptionMessage(sprintf('Money validation rule accepts a number as a bound only in decimal notation (e.g. "max:10000"), "%s" given.', $comparison));

        Validator::make(['price' => '1'], ['price' => 'money:EUR,' . $comparison])->passes();
    }

    public function testComparesWithFieldInPrecisionOfCurrency(): void
    {
        $rules = ['paid' => 'money:currency,lte:total'];

        $this->assertSame(
            'The paid field must be less than or equal to ¥1,000.',
            self::error(['paid' => '1001', 'total' => '1000', 'currency' => 'JPY'], $rules),
        );
        $this->assertSame(
            'The paid field cannot be compared with total.',
            self::error(['paid' => '1', 'total' => '1000.5', 'currency' => 'JPY'], $rules),
        );
        $this->assertSame(
            "The paid field must be less than or equal to BHD\u{00A0}1.234.",
            self::error(['paid' => '1.235', 'total' => '1.234', 'currency' => 'BHD'], $rules),
        );
    }

    public function testComparesWithFieldsWithWildcards(): void
    {
        $data = ['items' => [
            ['paid' => '101', 'price' => '100', 'currency' => 'EUR'],
            ['paid' => '100', 'price' => '100', 'currency' => 'EUR'],
            ['paid' => '1', 'price' => '1.5', 'currency' => 'JPY'],
        ]];
        $errors = [
            'items.0.paid' => ['The items.0.paid field must be less than or equal to €100.00.'],
            'items.2.paid' => ['The items.2.paid field cannot be compared with items.2.price.'],
        ];

        $this->assertSame($errors, Validator::make($data, ['items.*.paid' => 'money:items.*.currency,lte:items.*.price'])->errors()->toArray());
        $this->assertSame(
            $errors,
            Validator::make($data, [
                'items.*.paid' => [MoneyAmount::currencyField('items.*.currency')->lte(MoneyAmount::field('items.*.price'))],
            ])->errors()->toArray(),
        );
    }

    public function testShowsCustomNameOfOtherField(): void
    {
        $data = ['price' => '1', 'limit' => 'abc'];
        $attributes = ['limit' => 'credit limit'];

        $this->assertSame(
            'The price field cannot be compared with credit limit.',
            Validator::make($data, ['price' => 'money:EUR,max:limit'], attributes: $attributes)->errors()->first(),
        );
        $this->assertSame(
            'The price field cannot be compared with credit limit.',
            Validator::make($data, ['price' => [MoneyAmount::currency('EUR')->max(MoneyAmount::field('limit'))]], attributes: $attributes)->errors()->first(),
        );
    }

    public function testShowsNameOfOtherFieldWithoutValidator(): void
    {
        $messages = [];
        MoneyAmount::currency('EUR')
            ->max(MoneyAmount::field('limit'))
            ->setData(['limit' => 'abc'])
            ->validate('price', '1', function (string $message) use (&$messages): object {
                $messages[] = $message;
                return new class () {
                    /**
                     * @param array<string, string> $replace
                     */
                    public function translateChoice(int $number, array $replace): void
                    {
                        Assert::assertSame('limit', $replace['other']);
                    }
                };
            });

        $this->assertSame(['money::validation.comparison_invalid'], $messages);
    }

    public function testUsesCustomMessageWithOtherField(): void
    {
        $messages = ['price.money' => 'At most :value (:decimal) by :other.'];

        $this->assertSame(
            'At most €100.00 (100) by limit.',
            self::error(['price' => '101', 'limit' => '100'], ['price' => 'money:EUR,max:limit'], $messages),
        );
    }

    public function testStringIsNumberInObjectNotation(): void
    {
        $this->expectException(InvalidNumberException::class);

        MoneyAmount::currency('EUR')->max('10O');
    }

    public function testCreatesFieldReference(): void
    {
        $this->assertEquals(new FieldReference('limit'), MoneyAmount::field('limit'));
    }

    public function testTranslatesInvalidComparisonsToCzech(): void
    {
        $translator = $this->app->make('translator');
        $this->assertInstanceOf(Translator::class, $translator);
        $translator->setLocale('cs');

        $this->assertSame('Pole price nelze porovnat s limit.', self::error(['price' => '1', 'limit' => 'abc'], ['price' => 'money:EUR,max:limit']));
        $this->assertSame(
            'Pole price nelze porovnat s neplatnou hranicí.',
            self::error(['price' => '1'], ['price' => [MoneyAmount::currency('EUR')->max(fn (): string => 'abc')]]),
        );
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
