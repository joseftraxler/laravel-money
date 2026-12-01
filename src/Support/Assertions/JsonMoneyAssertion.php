<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidJsonException;

/**
 * Assertions on decoded JSON data that contain the "decimal" and "currency" keys, returned
 * by JsonAssertion::hasDecimalAndCurrencyKeys(). Methods has… check the data and return the assertion,
 * value() returns the data as given with the types of the keys narrowed by the checks.
 *
 * @template-covariant TDecimal
 * @template-covariant TCurrency
 *
 * @internal
 */
final class JsonMoneyAssertion
{
    /**
     * @param array{decimal: TDecimal, currency: TCurrency} $data
     */
    public function __construct(
        private readonly array $data,
    ) {
    }

    /**
     * toJson() writes the decimal as a string, a JSON number with a fractional part or an exponent
     * has already been rounded as a float.
     *
     * @return self<TDecimal&(int|string), TCurrency>
     *
     * @throws InvalidJsonException when the decimal is neither a string nor an integer
     */
    public function hasStringOrIntegerDecimal(): self
    {
        $data = $this->data;
        if (! is_string($data['decimal']) && ! is_int($data['decimal'])) {
            throw InvalidJsonException::becauseDecimalIsNeitherStringNorInteger($data['decimal']);
        }
        return new self($data);
    }

    /**
     * @return self<TDecimal, TCurrency&non-empty-string>
     *
     * @throws InvalidJsonException when the currency is not a non-empty string
     */
    public function hasNonEmptyStringCurrency(): self
    {
        $data = $this->data;
        if (! is_string($data['currency']) || $data['currency'] === '') {
            throw InvalidJsonException::becauseCurrencyIsEmptyOrNotString();
        }
        return new self($data);
    }

    /**
     * @return array{decimal: TDecimal, currency: TCurrency}
     */
    public function value(): array
    {
        return $this->data;
    }
}
