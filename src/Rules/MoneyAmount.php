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
use JosefTraxler\LaravelMoney\Facades\MoneyDataProvider;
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
 * The service provider registers the same check as the string rule "money", e.g. "money:EUR".
 */
final class MoneyAmount implements DataAwareRule, ValidationRule
{
    /** @var array<array-key, mixed> */
    private array $data = [];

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
     * Creates the rule from the parameters of the string rule "money" as a money cast reads its argument:
     * a three-letter uppercase code is a fixed currency ("money:EUR"), another value the field of the currency
     * ("money:paid_currency") and no parameter the default currency ("money").
     *
     * @param array<array-key, string> $parameters
     *
     * @throws InvalidConfigurationException when there is no parameter and no default currency
     *
     * @internal
     */
    public static function fromParameters(array $parameters): self
    {
        $currency = $parameters[0] ?? null;

        return match (true) {
            $currency === null => self::defaultCurrency(),
            preg_match('/^[A-Z]{3}\z/', $currency) === 1 => self::currency($currency),
            default => self::currencyField($currency),
        };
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
     * by the number (the precision of the currency for the decimal places, otherwise 0).
     *
     * @return array{key: string, number: int, replace: array<string, string>}|null
     *
     * @throws InvalidConfigurationException when the precision of the currency in the configuration is invalid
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
        if ($amount === null) {
            return ['key' => 'money::validation.amount', 'number' => 0, 'replace' => []];
        }

        $currency = $this->resolveCurrency($attribute);
        if ($currency === null) {
            return ['key' => 'money::validation.currency', 'number' => 0, 'replace' => []];
        }

        // the same check as Money::fromDecimal() does for a string, zeros beyond the precision do not change the amount
        $precision = $currency->getPrecision();
        if (Calculator::hasDigitsBeyond($amount, $precision)) {
            return ['key' => 'money::validation.decimal_places', 'number' => $precision, 'replace' => self::placeholders($currency)];
        }

        return null;
    }

    /**
     * The placeholders :currency and :precision of a message, both empty when the currency cannot be resolved,
     * so that a custom message does not show them literally and the invalid value from the input is not shown.
     *
     * @return array{currency: string, precision: string}
     *
     * @throws InvalidConfigurationException when the precision of the currency in the configuration is invalid
     *
     * @internal shared with the string rule "money"
     */
    public function replacements(string $attribute): array
    {
        $currency = $this->resolveCurrency($attribute);
        return $currency === null ? ['currency' => '', 'precision' => ''] : self::placeholders($currency);
    }

    /**
     * @return array{currency: string, precision: string}
     */
    private static function placeholders(Contracts\Currency $currency): array
    {
        return ['currency' => $currency->getCode(), 'precision' => (string) $currency->getPrecision()];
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
