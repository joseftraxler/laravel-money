<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidRuleException;
use JosefTraxler\LaravelMoney\Facades\MoneyDataProvider;
use JosefTraxler\LaravelMoney\Formatters\MoneyFormatter;
use JosefTraxler\LaravelMoney\Money;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\Calculator;
use JosefTraxler\LaravelMoney\Support\FloatConverter;
use JosefTraxler\LaravelMoney\Support\Iso4217;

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

    /** @var list<array{TComparison, numeric-string|Contracts\Money|FieldReference|TBoundCallback}> */
    private array $comparisons = [];

    private function __construct(
        private readonly mixed $currency,
        private readonly ?string $currencyField,
    ) {
    }

    /**
     * An amount in the given currency code or Currencyable. The currency may come from the input, e.g. from another
     * field of a Filament form, so any other value (a missing currency, an invalid code, an array…) fails
     * the validation instead of throwing.
     */
    public static function currency(mixed $currency): self
    {
        return new self($currency, currencyField: null);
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
        return new self(currency: null, currencyField: $field);
    }

    /**
     * An amount in the default currency from the configuration (money.default_currency).
     *
     * @throws InvalidConfigurationException when there is no default currency
     */
    public static function defaultCurrency(): self
    {
        return new self(
            MoneyDataProvider::defaultCurrency() ?? throw InvalidConfigurationException::becauseDefaultCurrencyIsMissing(),
            currencyField: null,
        );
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
     * the currency parameter the currency is the default one ("money" or "money:gt:0").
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
        // a field name with a colon is not supported, a parameter with a colon is a comparison
        $currency = isset($parameters[0]) && ! str_contains($parameters[0], ':') ? array_shift($parameters) : null;

        $rule = match (true) {
            $currency === null => self::defaultCurrency(),
            Iso4217::isCode($currency) => self::currency($currency),
            default => self::currencyField($currency),
        };

        foreach ($parameters as $parameter) {
            $parts = explode(':', $parameter, limit: 2);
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
     * @param array<array-key, mixed> $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;
        return $this;
    }

    /**
     * The validator gives the names of the fields compared with the amount as Laravel shows them (:other).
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
     * once per validation.
     *
     * @return array{key: string, number: int, replace: TReplace}|null
     *
     * @throws InvalidConfigurationException when the precision of the currency in the configuration is invalid
     *
     * @internal shared with the string rule "money"
     */
    public function failure(string $attribute, mixed $value): ?array
    {
        // money (e.g. the state of a Livewire component or a Filament form) is validated by its decimal
        $amount = $value instanceof Contracts\Money ? $value->getDecimal() : self::amountOf($value);
        $currency = $this->resolveCurrency($attribute);
        // the placeholders are empty when they are unknown, the invalid value of the currency from the input is not shown
        $replace = [
            'currency' => (string) $currency?->getCode(),
            'precision' => (string) $currency?->getPrecision(),
            'value' => '',
            'decimal' => '',
            'other' => '',
        ];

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

        $money = Money::fromDecimal($amount, $currency);
        foreach ($this->comparisons as [$comparison, $bound]) {
            $failure = $this->comparisonFailure($comparison, $bound, $attribute, $money, $replace);
            if ($failure !== null) {
                return $failure;
            }
        }

        return null;
    }

    /**
     * The failure of a comparison of the money with its bound, null when it holds or the bound is empty.
     *
     * @param TComparison $comparison
     * @param numeric-string|Contracts\Money|FieldReference|TBoundCallback $bound
     * @param TReplace $replace
     * @return array{key: string, number: int, replace: TReplace}|null
     */
    private function comparisonFailure(
        string $comparison,
        string|Contracts\Money|FieldReference|Closure $bound,
        string $attribute,
        Money $money,
        array $replace,
    ): ?array {
        $other = '';
        if ($bound instanceof FieldReference) {
            $field = self::withKeysOf($bound->field, $attribute);
            $other = $this->validator instanceof Validator ? $this->validator->getDisplayableAttribute($field) : $field;
            $bound = $this->fieldBound($field, $money->getCurrency());
            if ($bound === false) {
                return self::failed('comparison_invalid', [...$replace, 'other' => $other]);
            }
        } elseif ($bound instanceof Closure) {
            $bound = $this->callbackBound($bound, $money);
            if ($bound === false) {
                return self::failed('bound_invalid', $replace);
            }
        }
        // an empty field or callback leaves the comparison to the required rule of the bound
        if ($bound === null) {
            return null;
        }

        $decimal = self::boundOf($bound, $money);
        // money in another currency is a bound for another currency than the one of the input
        if ($decimal === null) {
            return self::failed('currency', $replace);
        }
        if (self::holds($comparison, Calculator::compareDecimals($money->getDecimal(), $decimal))) {
            return null;
        }

        return self::failed($comparison, [
            ...$replace,
            'value' => self::humanReadable($decimal, $money->getCurrency()),
            'decimal' => $decimal,
            'other' => $other,
        ]);
    }

    /**
     * The value of another field as a bound, input in the currency of the amount with the same rules; a missing field
     * (e.g. a typo in its name) fails instead of turning the comparison off.
     *
     * @return numeric-string|false|null
     */
    private function fieldBound(string $field, Contracts\Currency $currency): string|false|null
    {
        return Arr::has($this->data, $field) ? self::otherAmount(Arr::get($this->data, $field), $currency) : false;
    }

    /**
     * The bound returned by a callback, which may come from the input, e.g. from the state of another field
     * in Filament; null for an empty bound and false for a bound that is neither money nor an amount.
     *
     * @param TBoundCallback $callback
     * @return numeric-string|Contracts\Money|false|null
     */
    private function callbackBound(Closure $callback, Money $money): string|Contracts\Money|false|null
    {
        $result = $callback($money, $this->data);
        return match (true) {
            $result === null, $result === '' => null,
            $result instanceof Contracts\Money => $result,
            default => self::amountOf($result) ?? false,
        };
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
        $this->comparisons[] = [$comparison, match (true) {
            $bound instanceof Closure, $bound instanceof FieldReference, $bound instanceof Contracts\Money => $bound,
            is_int($bound) => (string) $bound,
            is_float($bound) => FloatConverter::toDecimal($bound),
            default => Assert::thatAmount($bound)->isInDecimalNotation()->value(),
        }];
        return $this;
    }

    /**
     * An amount as a decimal number, a float with 15 significant digits as by Money::fromDecimal(), null when
     * it is not an integer, a finite float or a string in decimal notation.
     *
     * @return numeric-string|null
     */
    private static function amountOf(mixed $value): ?string
    {
        return match (true) {
            is_int($value) => (string) $value,
            is_float($value) && is_finite($value) => FloatConverter::toDecimal($value),
            is_string($value) && Calculator::isAmountNotation($value) => $value,
            default => null,
        };
    }

    /**
     * The amount of another field, null for an empty field and false for a value that is neither an amount
     * in the precision of the currency nor money in the currency.
     *
     * @return numeric-string|false|null
     */
    private static function otherAmount(mixed $value, Contracts\Currency $currency): string|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof Contracts\Money) {
            return $value->getCurrency()->equals($currency) ? $value->getDecimal() : false;
        }
        $amount = self::amountOf($value);
        return $amount === null || Calculator::hasDigitsBeyond($amount, $currency->getPrecision()) ? false : $amount;
    }

    /**
     * The bound as a decimal number, null for money in another currency than the amount.
     *
     * @param numeric-string|Contracts\Money $bound
     * @return numeric-string|null
     */
    private static function boundOf(string|Contracts\Money $bound, Money $money): ?string
    {
        if ($bound instanceof Contracts\Money) {
            return $bound->getCurrency()->equals($money->getCurrency()) ? $bound->getDecimal() : null;
        }
        /** @var numeric-string without the plus sign, e.g. "0" for "+0" in the message */
        return ltrim($bound, '+');
    }

    /**
     * The bound formatted as money in the locale of the application, as Money is printed in Blade. A bound with more
     * decimal places than the currency is formatted with all of them (e.g. "€0.001"), so it is not shown rounded.
     *
     * @param numeric-string $bound
     */
    private static function humanReadable(string $bound, Contracts\Currency $currency): string
    {
        return Calculator::hasDigitsBeyond($bound, $currency->getPrecision())
            ? MoneyFormatter::humanReadableDecimal($bound, $currency)
            : Money::fromDecimal($bound, $currency)->toHumanReadable();
    }

    /**
     * @param TComparison $comparison
     * @param -1|0|1 $result the comparison of the amount with the bound
     */
    private static function holds(string $comparison, int $result): bool
    {
        return match ($comparison) {
            'gt' => $result > 0,
            'gte', 'min' => $result >= 0,
            'lt' => $result < 0,
            'lte', 'max' => $result <= 0,
        };
    }

    /**
     * The given currency or the currency of the field, null when it is not a currency code or Currencyable.
     */
    private function resolveCurrency(string $attribute): ?Contracts\Currency
    {
        $currency = $this->currencyField === null
            ? $this->currency
            : Arr::get($this->data, self::withKeysOf($this->currencyField, $attribute));
        if (! (is_string($currency) && $currency !== '') && ! $currency instanceof Contracts\Currencyable) {
            return null;
        }
        try {
            return Currency::of($currency);
        } catch (InvalidCurrencyException) {
            return null;
        }
    }

    /**
     * The field with its asterisks replaced by the keys at the same positions in the validated attribute,
     * e.g. "items.2.currency" for "items.*.currency" and "items.2.price".
     */
    private static function withKeysOf(string $field, string $attribute): string
    {
        $keys = explode('.', $attribute);
        $segments = explode('.', $field);
        foreach ($segments as $position => $segment) {
            if ($segment === '*' && isset($keys[$position])) {
                $segments[$position] = $keys[$position];
            }
        }
        return implode('.', $segments);
    }
}
