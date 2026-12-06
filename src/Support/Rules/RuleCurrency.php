<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Rules;

use Illuminate\Support\Arr;
use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;

/**
 * The currency of the rule MoneyAmount, given (a currency code or Currencyable, possibly from the input) or taken
 * from another field of the validated data. Any other value resolves to no currency instead of throwing,
 * so the rule fails as an invalid currency.
 *
 * @internal
 */
final readonly class RuleCurrency
{
    private function __construct(
        private mixed $currency,
        private ?string $field,
    ) {
    }

    public static function given(mixed $currency): self
    {
        return new self($currency, field: null);
    }

    /**
     * The currency of another field in dot notation, where an asterisk is the key at the same position in the name
     * of the validated field.
     */
    public static function ofField(string $field): self
    {
        return new self(currency: null, field: $field);
    }

    /**
     * The given currency or the currency of the field, null when it is not a currency code or Currencyable.
     *
     * @param array<array-key, mixed> $data
     */
    public function resolve(array $data, string $attribute): ?Contracts\Currency
    {
        $currency = $this->field === null
            ? $this->currency
            : Arr::get($data, ValidatedInput::fieldWithKeysOf($this->field, $attribute));
        if (! (is_string($currency) && $currency !== '') && ! $currency instanceof Contracts\Currencyable) {
            return null;
        }
        try {
            return Currency::of($currency);
        } catch (InvalidCurrencyException) {
            return null;
        }
    }
}
