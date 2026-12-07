<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Support\Facades\App;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidRuleException;
use JosefTraxler\LaravelMoney\Facades\MoneyDataProvider;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Support\Calculator;
use JosefTraxler\LaravelMoney\Support\Iso4217;
use JosefTraxler\LaravelMoney\Support\Rules\AmountComparison;
use JosefTraxler\LaravelMoney\Support\Rules\LocalizedInput;
use JosefTraxler\LaravelMoney\Support\Rules\RuleCurrency;
use JosefTraxler\LaravelMoney\Support\Rules\ValidatedInput;

/**
 * Validates an amount of money by the precision of its currency, so that an amount accepted by the rule is accepted
 * by Money::fromDecimal() without rounding, e.g. "19.99" or "19.9900" for EUR, but not "19.999". The amount is
 * an integer, a numeric-string in decimal notation (not e.g. "1e2" or " 2") or a finite float, which is used
 * with 15 significant digits like by Money::fromDecimal() (19.999 fails for EUR instead of being rounded to 20.00).
 *
 * Money (e.g. the state of a Livewire component or a Filament form) passes in the currency of the rule and is compared
 * by its decimal, money in another currency fails as an invalid currency.
 *
 * The currency is given, the default currency or taken from another field of the validated data. The rule fails
 * with a translated message for an amount that is not a number, has more decimal places than the precision
 * of the currency or whose currency is missing or not a currency code; it does not throw for invalid input.
 * An empty amount is left to the rules required and nullable, as in other Laravel rules.
 *
 * The amount can be compared exactly with bounds (gt(), gte(), lt(), lte(), min() and max()) instead of the size rules
 * of Laravel, which compare the length of a string without a numeric rule. A bound is a number, money, another field
 * (MoneyAmount::field()) or a callback.
 *
 * With a locale (locale()), a string is read in the format of the locale as Money::fromHumanReadable() reads it
 * (e.g. "1.234,50" in de) and a passed string is replaced in the validated data by its decimal ("1234.50").
 *
 * The service provider registers the same check as the string rule "money", e.g. "money:EUR,gt:0,lte:price".
 *
 * @phpstan-type TBound int|float|numeric-string|Contracts\Money
 * @phpstan-type TBoundCallback Closure(Money, array<array-key, mixed>): mixed
 * @phpstan-type TComparison 'gt'|'gte'|'lt'|'lte'|'min'|'max'
 * @phpstan-type TReplace array{currency: string, precision: string, value: string, decimal: string, other: string}
 */
final class MoneyAmount implements DataAwareRule, ValidationRule, ValidatorAwareRule
{
    /** @var list<TComparison> */
    private const array COMPARISONS = ['gt', 'gte', 'lt', 'lte', 'min', 'max'];

    /** @var array<array-key, mixed> */
    private array $data = [];

    private ?ValidatorContract $validator = null;

    /** @var list<AmountComparison> */
    private array $comparisons = [];

    private bool $isLocalized = false;

    private ?string $locale = null;

    private function __construct(
        private readonly RuleCurrency $currency,
    ) {
    }

    /**
     * An amount in the given currency code or Currencyable. The currency may come from the input, e.g. from another
     * field of a Filament form, so any other value (a missing currency, an invalid code, an array…) fails
     * the validation instead of throwing.
     */
    public static function currency(mixed $currency): self
    {
        return new self(RuleCurrency::given($currency));
    }

    /**
     * An amount in the currency of another field given in dot notation, e.g. "paid_currency" or "items.*.currency",
     * where an asterisk is the key at the same position in the name of the validated field
     * ("items.2.currency" for "items.2.price"). The rule gets only the name of the field, not its pattern, so unlike
     * the string rule, which replaces the asterisks by the keys of the pattern in order, it fits a currency field
     * with the asterisks at the same positions (e.g. next to the amount).
     */
    public static function currencyField(string $field): self
    {
        return new self(RuleCurrency::ofField($field));
    }

    /**
     * An amount in the default currency from the configuration (money.default_currency).
     *
     * @throws InvalidConfigurationException when there is no default currency
     */
    public static function defaultCurrency(): self
    {
        return new self(RuleCurrency::given(
            MoneyDataProvider::defaultCurrency() ?? throw InvalidConfigurationException::becauseDefaultCurrencyIsMissing(),
        ));
    }

    /**
     * Another field of the validated data as a bound, e.g. ->lte(MoneyAmount::field('price')), in dot notation,
     * where an asterisk is the key at the same position in the name of the validated field as in currencyField().
     * Its value is an amount in the currency of the validated amount with the same rules (a number in decimal notation
     * without more decimal places than the currency) or money in that currency, an empty field (null or "") skips
     * the comparison, a missing field or an invalid value fails it.
     */
    public static function field(string $field): FieldReference
    {
        return new FieldReference($field);
    }

    /**
     * Creates the rule from the parameters of the string rule "money". The first parameter is read as a money cast
     * reads its argument: a three-letter uppercase code is a fixed currency ("money:EUR"), another value the field
     * of the currency ("money:paid_currency"). The comparisons follow as "name:bound" ("money:EUR,gt:0,max:100"),
     * where a bound in decimal notation is a number and another one a field ("money:EUR,lte:price"), without
     * the currency parameter the currency is the default one ("money" or "money:gt:0"). The locale is given
     * as "locale:code" or "locale" for the locale of the application ("money:EUR,locale:de"); a first parameter
     * "locale" without a code is the field of the currency as before ("money:locale"), the locale of the application
     * follows another parameter then ("money:EUR,locale" or "money:gt:0,locale").
     *
     * @param list<string> $parameters
     *
     * @throws InvalidConfigurationException when there is no currency parameter and no default currency
     * @throws InvalidRuleException when a comparison is unknown, has no bound or a number not in decimal notation
     *
     * @internal
     */
    public static function fromParameters(array $parameters): self
    {
        // a field name with a colon is not supported, a parameter with a colon is a comparison or the locale
        $currency = isset($parameters[0]) && ! str_contains($parameters[0], ':') ? array_shift($parameters) : null;

        $rule = match (true) {
            $currency === null => self::defaultCurrency(),
            Iso4217::isCode($currency) => self::currency($currency),
            default => self::currencyField($currency),
        };

        foreach ($parameters as $parameter) {
            $parts = explode(':', $parameter, limit: 2);
            if ($parts[0] === 'locale') {
                $rule->locale($parts[1] ?? null);
                continue;
            }
            $comparison = array_find(self::COMPARISONS, static fn (string $comparison): bool => $comparison === $parts[0]);
            $bound = $parts[1] ?? '';
            if ($comparison === null || $bound === '') {
                throw InvalidRuleException::becauseComparisonIsUnknown($parameter);
            }
            // a number with a typo (e.g. "1e4" or ".5") would be read as a field and the comparison would be skipped
            if (! Calculator::isAmountNotation($bound) && is_numeric($bound)) {
                throw InvalidRuleException::becauseBoundIsNotInDecimalNotation($parameter);
            }
            $rule->addComparison($comparison, Calculator::isAmountNotation($bound) ? $bound : self::field($bound));
        }

        return $rule;
    }

    /**
     * The amount must be greater than the bound. The bound may have more decimal places than the currency. Money
     * fits a fixed currency, for another currency of the amount it fails as an invalid currency. Another field
     * is given by MoneyAmount::field(), a string is always a number. A callback gets the validated money
     * and the validated data and returns the bound, e.g. by the currency or the state of another field in Filament;
     * null or an empty string skips the comparison, an invalid bound fails it. It should have no side effects.
     *
     * @param TBound|FieldReference|TBoundCallback $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public function gt(int|float|string|Contracts\Money|FieldReference|Closure $bound): static
    {
        return $this->addComparison('gt', $bound);
    }

    /**
     * The amount must be greater than or equal to the bound, see gt().
     *
     * @param TBound|FieldReference|TBoundCallback $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public function gte(int|float|string|Contracts\Money|FieldReference|Closure $bound): static
    {
        return $this->addComparison('gte', $bound);
    }

    /**
     * The amount must be less than the bound, see gt().
     *
     * @param TBound|FieldReference|TBoundCallback $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public function lt(int|float|string|Contracts\Money|FieldReference|Closure $bound): static
    {
        return $this->addComparison('lt', $bound);
    }

    /**
     * The amount must be less than or equal to the bound, see gt().
     *
     * @param TBound|FieldReference|TBoundCallback $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public function lte(int|float|string|Contracts\Money|FieldReference|Closure $bound): static
    {
        return $this->addComparison('lte', $bound);
    }

    /**
     * The amount must be at least the bound, as gte() with the message of min, see gt().
     *
     * @param TBound|FieldReference|TBoundCallback $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public function min(int|float|string|Contracts\Money|FieldReference|Closure $bound): static
    {
        return $this->addComparison('min', $bound);
    }

    /**
     * The amount must be at most the bound, as lte() with the message of max, see gt().
     *
     * @param TBound|FieldReference|TBoundCallback $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public function max(int|float|string|Contracts\Money|FieldReference|Closure $bound): static
    {
        return $this->addComparison('max', $bound);
    }

    /**
     * Reads a string in the format of the locale by the bound AmountParser as Money::fromHumanReadable() does,
     * e.g. "1.234,50" in de, null or an empty string for the locale of the application when the input is validated.
     * A string in another format fails as not a number, decimal notation is not a fallback ("1.234" is 1234 in de),
     * numbers and money are validated as without a locale. Another field compared with the amount
     * (MoneyAmount::field()) is read in the same locale.
     *
     * A passed string is replaced in the data of the validator by its decimal (e.g. "1234.50"), so that the validated
     * data go to the casts as they are; the request keeps the input as typed. A field already replaced by the rule
     * is read as the decimal, regardless of the order of the fields. Other rules of the same field see the input
     * or the decimal by their order, they are not meant to be combined with the rule.
     */
    public function locale(?string $locale = null): static
    {
        $this->isLocalized = true;
        $this->locale = $locale !== '' ? $locale : null;
        return $this;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;
        return $this;
    }

    /**
     * The validator gives the names of the fields compared with the amount as Laravel shows them (:other)
     * and the data to which a localized amount is written back as its decimal.
     */
    public function setValidator(ValidatorContract $validator): static
    {
        $this->validator = $validator;
        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $failure = $this->failure($attribute, $value);
        if ($failure !== null) {
            $fail($failure['key'])->translateChoice($failure['number'], $failure['replace']);
        }
    }

    /**
     * The failure of the amount, null when it passes. The key of the translation is translated as a choice
     * by the number (the precision of the currency for the decimal places, otherwise 0) with the placeholders
     * :currency, :precision, :value (the bound of the failed comparison formatted for the locale of the application)
     * :decimal (the bound as a decimal number) and :other (the compared field). The comparisons are checked
     * after the format of the amount, the first one that does not hold fails, a callback of a bound is called
     * once per validation. With a locale, a passed string is written back to the data of the validator
     * as its decimal.
     *
     * @return array{key: string, number: int, replace: TReplace}|null
     *
     * @throws InvalidConfigurationException when the precision of the currency in the configuration is invalid
     *
     * @internal shared with the string rule "money"
     */
    public function failure(string $attribute, mixed $value): ?array
    {
        $currency = $this->currency->resolve($this->data, $attribute);
        $input = $this->localizedInput();
        $amount = self::amountOf($value, $attribute, $currency, $input);
        // the placeholders are empty when they are unknown, the invalid value of the currency from the input is not shown
        $replace = [
            'currency' => (string) $currency?->getCode(),
            'precision' => (string) $currency?->getPrecision(),
            'value' => '',
            'decimal' => '',
            'other' => '',
        ];

        // a localized string cannot be read without the currency
        if ($input !== null && $currency === null && is_string($value)) {
            return self::failed('currency', $replace);
        }
        if ($amount === null) {
            return self::failed('amount', $replace);
        }
        // money in another currency than the rule fails as an invalid currency, as money of a bound does
        if ($currency === null || ($value instanceof Contracts\Money && ! $value->getCurrency()->equals($currency))) {
            return self::failed('currency', $replace);
        }

        // the same check as Money::fromDecimal() does for a string, zeros beyond the precision do not change the amount
        $precision = $currency->getPrecision();
        if (Calculator::hasDigitsBeyond($amount, $precision)) {
            return self::failed('decimal_places', $replace, number: $precision);
        }

        return $this->comparisonFailure($attribute, $value, $amount, $currency, $input, $replace);
    }

    /**
     * The reader of a localized string in the locale of the rule (the locale of the application by default), null
     * without a locale.
     */
    private function localizedInput(): ?LocalizedInput
    {
        return $this->isLocalized ? new LocalizedInput($this->locale ?? App::getLocale(), $this->validator) : null;
    }

    /**
     * The amount of the value as a decimal, null when it is not an amount. Money (e.g. the state of a Livewire
     * component or a Filament form) is validated by its decimal, a string with a locale is read in the locale
     * when the currency is known.
     *
     * @return numeric-string|null
     */
    private static function amountOf(mixed $value, string $attribute, ?Contracts\Currency $currency, ?LocalizedInput $input): ?string
    {
        return match (true) {
            $value instanceof Contracts\Money => $value->getDecimal(),
            $input !== null && $currency !== null => $input->amountOf($value, $attribute, $currency),
            default => ValidatedInput::amountOf($value),
        };
    }

    /**
     * The failure of the first comparison that does not hold, null when all of them hold. A passed string read
     * in the locale is then written back to the data of the validator as its decimal.
     *
     * @param numeric-string $amount
     * @param TReplace $replace
     * @return array{key: string, number: int, replace: TReplace}|null
     */
    private function comparisonFailure(
        string $attribute,
        mixed $value,
        string $amount,
        Contracts\Currency $currency,
        ?LocalizedInput $input,
        array $replace,
    ): ?array {
        $money = Money::fromDecimal($amount, $currency);
        foreach ($this->comparisons as $comparison) {
            $failure = $comparison->failure($money, $attribute, $this->data, $this->validator, $replace, $input);
            if ($failure !== null) {
                return self::failed(...$failure);
            }
        }

        if ($input !== null && is_string($value)) {
            $input->normalize($attribute, $value, $amount);
        }

        return null;
    }

    /**
     * @param TReplace $replace
     * @return array{key: string, number: int, replace: TReplace}
     */
    private static function failed(string $key, array $replace, int $number = 0): array
    {
        return ['key' => 'money::validation.' . $key, 'number' => $number, 'replace' => $replace];
    }

    /**
     * @param TComparison $comparison
     * @param TBound|FieldReference|TBoundCallback $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    private function addComparison(string $comparison, int|float|string|Contracts\Money|FieldReference|Closure $bound): static
    {
        $this->comparisons[] = AmountComparison::of($comparison, $bound);
        return $this;
    }
}
