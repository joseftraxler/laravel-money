<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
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

/**
 * Validates an amount of money by the precision of its currency, so that an amount accepted by the rule is accepted
 * by Money::fromDecimal() without rounding, e.g. "19.99" or "19.9900" for EUR, but not "19.999". The amount is
 * an integer, a numeric-string in decimal notation (not e.g. "1e2" or " 2") or a finite float, which is used
 * with 15 significant digits like by Money::fromDecimal() (19.999 fails for EUR instead of being rounded to 20.00).
 *
 * The currency is given, the default currency or taken from another field of the validated data. The rule fails
 * with a translated message for an amount that is not a number, has more decimal places than the precision
 * of the currency or whose currency is missing or not a currency code; it does not throw for invalid input.
 * An empty amount is left to the rules required and nullable, as in other Laravel rules.
 *
 * The amount can be compared exactly with bounds (gt(), gte(), lt(), lte(), min() and max()) instead of the size rules
 * of Laravel, which compare the length of a string without a numeric rule.
 * The service provider registers the same check as the string rule "money", e.g. "money:EUR,gt:0".
 *
 * @phpstan-type TBound int|float|numeric-string|Contracts\Money
 * @phpstan-type TComparison 'gt'|'gte'|'lt'|'lte'|'min'|'max'
 */
final class MoneyAmount implements DataAwareRule, ValidationRule
{
    /** @var list<TComparison> */
    private const array COMPARISONS = ['gt', 'gte', 'lt', 'lte', 'min', 'max'];

    /** @var array<array-key, mixed> */
    private array $data = [];

    /** @var list<array{TComparison, numeric-string|Contracts\Money|Closure(Money): TBound}> */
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
     * Creates the rule from the parameters of the string rule "money". The first parameter is read as a money cast
     * reads its argument: a three-letter uppercase code is a fixed currency ("money:EUR"), another value the field
     * of the currency ("money:paid_currency"). The comparisons follow as "name:bound" ("money:EUR,gt:0,max:100"),
     * without the currency parameter the currency is the default one ("money" or "money:gt:0").
     *
     * @param array<array-key, string> $parameters
     *
     * @throws InvalidConfigurationException when there is no currency parameter and no default currency
     * @throws InvalidRuleException when a comparison is unknown
     * @throws InvalidNumberException when a bound is not a number in decimal notation
     *
     * @internal
     */
    public static function fromParameters(array $parameters): self
    {
        $parameters = array_values($parameters);
        // a field name with a colon is not supported, a parameter with a colon is a comparison
        $currency = isset($parameters[0]) && ! str_contains($parameters[0], ':') ? array_shift($parameters) : null;

        $rule = match (true) {
            $currency === null => self::defaultCurrency(),
            preg_match('/^[A-Z]{3}\z/', $currency) === 1 => self::currency($currency),
            default => self::currencyField($currency),
        };

        foreach ($parameters as $parameter) {
            $parts = explode(':', $parameter, limit: 2);
            $comparison = array_find(self::COMPARISONS, static fn (string $comparison): bool => $comparison === $parts[0]);
            if ($comparison === null || ! isset($parts[1])) {
                throw InvalidRuleException::becauseComparisonIsUnknown($parameter);
            }
            /** @var numeric-string $bound checked by addComparison() */
            $bound = $parts[1];
            $rule->addComparison($comparison, $bound);
        }

        return $rule;
    }

    /**
     * The amount must be greater than the bound. The bound may have more decimal places than the currency. Money
     * fits a fixed currency, for another currency of the amount it fails as an invalid currency. A callback gets
     * the validated money and returns the bound, e.g. by its currency; it should have no side effects.
     *
     * @param TBound|Closure(Money): TBound $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public function gt(int|float|string|Contracts\Money|Closure $bound): static
    {
        return $this->addComparison('gt', $bound);
    }

    /**
     * The amount must be greater than or equal to the bound, see gt().
     *
     * @param TBound|Closure(Money): TBound $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public function gte(int|float|string|Contracts\Money|Closure $bound): static
    {
        return $this->addComparison('gte', $bound);
    }

    /**
     * The amount must be less than the bound, see gt().
     *
     * @param TBound|Closure(Money): TBound $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public function lt(int|float|string|Contracts\Money|Closure $bound): static
    {
        return $this->addComparison('lt', $bound);
    }

    /**
     * The amount must be less than or equal to the bound, see gt().
     *
     * @param TBound|Closure(Money): TBound $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public function lte(int|float|string|Contracts\Money|Closure $bound): static
    {
        return $this->addComparison('lte', $bound);
    }

    /**
     * The amount must be at least the bound, as gte() with the message of min, see gt().
     *
     * @param TBound|Closure(Money): TBound $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public function min(int|float|string|Contracts\Money|Closure $bound): static
    {
        return $this->addComparison('min', $bound);
    }

    /**
     * The amount must be at most the bound, as lte() with the message of max, see gt().
     *
     * @param TBound|Closure(Money): TBound $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    public function max(int|float|string|Contracts\Money|Closure $bound): static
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
     * and :decimal (the bound as a decimal number). The comparisons are checked
     * after the format of the amount, the first one that does not hold fails, a callback of a bound is called
     * once per validation.
     *
     * @return array{key: string, number: int, replace: array{currency: string, precision: string, value: string, decimal: string}}|null
     *
     * @throws InvalidConfigurationException when the precision of the currency in the configuration is invalid
     * @throws InvalidNumberException when a bound returned by a callback is not a number in decimal notation
     *
     * @internal shared with the string rule "money"
     */
    public function failure(string $attribute, mixed $value): ?array
    {
        $amount = match (true) {
            is_int($value) => (string) $value,
            is_float($value) && is_finite($value) => FloatConverter::toDecimal($value),
            is_string($value) && Calculator::isAmountNotation($value) => $value,
            default => null,
        };
        $currency = $this->resolveCurrency($attribute);
        // the placeholders are empty when they are unknown, the invalid value of the currency from the input is not shown
        $replace = $currency === null
            ? ['currency' => '', 'precision' => '', 'value' => '', 'decimal' => '']
            : ['currency' => $currency->getCode(), 'precision' => (string) $currency->getPrecision(), 'value' => '', 'decimal' => ''];

        if ($amount === null) {
            return ['key' => 'money::validation.amount', 'number' => 0, 'replace' => $replace];
        }
        if ($currency === null) {
            return ['key' => 'money::validation.currency', 'number' => 0, 'replace' => $replace];
        }

        // the same check as Money::fromDecimal() does for a string, zeros beyond the precision do not change the amount
        $precision = $currency->getPrecision();
        if (Calculator::hasDigitsBeyond($amount, $precision)) {
            return ['key' => 'money::validation.decimal_places', 'number' => $precision, 'replace' => $replace];
        }

        if ($this->comparisons === []) {
            return null;
        }
        $money = Money::fromDecimal($amount, $currency);
        foreach ($this->comparisons as [$comparison, $bound]) {
            $bound = self::boundOf($bound instanceof Closure ? self::bound($bound($money)) : $bound, $money);
            // money in another currency is a bound for another currency than the one of the input
            if ($bound === null) {
                return ['key' => 'money::validation.currency', 'number' => 0, 'replace' => $replace];
            }
            if (! self::holds($comparison, Calculator::compareDecimals($money->getDecimal(), $bound))) {
                return [
                    'key' => 'money::validation.' . $comparison,
                    'number' => 0,
                    'replace' => [...$replace, 'value' => self::humanReadable($bound, $currency), 'decimal' => $bound],
                ];
            }
        }

        return null;
    }

    /**
     * @param TComparison $comparison
     * @param TBound|Closure(Money): TBound $bound
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    private function addComparison(string $comparison, int|float|string|Contracts\Money|Closure $bound): static
    {
        $this->comparisons[] = [$comparison, $bound instanceof Closure ? $bound : self::bound($bound)];
        return $this;
    }

    /**
     * A float is used with 15 significant digits as by Money::fromDecimal().
     *
     * @return numeric-string|Contracts\Money
     *
     * @throws InvalidNumberException when the bound is not a number in decimal notation, NAN or INF
     */
    private static function bound(mixed $bound): string|Contracts\Money
    {
        return match (true) {
            $bound instanceof Contracts\Money => $bound,
            is_int($bound) => (string) $bound,
            is_float($bound) => FloatConverter::toDecimal($bound),
            is_string($bound) => Assert::thatAmount($bound)->isInDecimalNotation()->value(),
            default => throw InvalidNumberException::becauseAmountIsNotInDecimalNotation(get_debug_type($bound)),
        };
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
        $currency = $this->currencyField === null ? $this->currency : Arr::get($this->data, $this->fieldOf($attribute));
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
     * The currency field with its asterisks replaced by the keys at the same positions in the validated attribute,
     * e.g. "items.2.currency" for "items.*.currency" and "items.2.price".
     */
    private function fieldOf(string $attribute): string
    {
        $keys = explode('.', $attribute);
        $segments = explode('.', (string) $this->currencyField);
        foreach ($segments as $position => $segment) {
            if ($segment === '*' && isset($keys[$position])) {
                $segments[$position] = $keys[$position];
            }
        }
        return implode('.', $segments);
    }
}
