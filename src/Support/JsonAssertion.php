<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Exceptions\InvalidJsonException;

/**
 * Assertions on decoded JSON data of money serialized by toJson(), created by Assert::json().
 * Methods has… only check the data, methods as… check a value of the data and return it with the narrowed type.
 *
 * @internal
 */
final class JsonAssertion
{
    /**
     * @param array<mixed> $data
     */
    public function __construct(
        private readonly array $data,
    ) {
    }

    /**
     * @throws InvalidJsonException when the data do not contain the "decimal" and "currency" keys
     */
    public function hasDecimalAndCurrencyKeys(): void
    {
        if (! array_key_exists('decimal', $this->data) || ! array_key_exists('currency', $this->data)) {
            throw InvalidJsonException::becauseKeysAreMissing();
        }
    }

    /**
     * toJson() writes the decimal as a string, a JSON number with a fractional part or an exponent
     * has already been rounded as a float.
     *
     * @throws InvalidJsonException when the decimal is neither a string nor an integer
     */
    public function asStringOrIntegerDecimal(): int|string
    {
        $decimal = $this->data['decimal'];
        if (! is_string($decimal) && ! is_int($decimal)) {
            throw InvalidJsonException::becauseDecimalIsNeitherStringNorInteger($decimal);
        }
        return $decimal;
    }

    /**
     * @return non-empty-string
     *
     * @throws InvalidJsonException when the currency is not a non-empty string
     */
    public function asNonEmptyStringCurrency(): string
    {
        $currency = $this->data['currency'];
        if (! is_string($currency) || $currency === '') {
            throw InvalidJsonException::becauseCurrencyIsEmptyOrNotString();
        }
        return $currency;
    }
}
