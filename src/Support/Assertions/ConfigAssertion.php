<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Assertions;

use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;
use JosefTraxler\LaravelMoney\Support\Assert;

/**
 * Assertions on a value of the money configuration, created by Assert::thatConfig(). Methods is… check the value
 * and return the assertion, value() returns the value as given with the type narrowed by the checks.
 *
 * @template-covariant T
 *
 * @internal
 */
final class ConfigAssertion
{
    /**
     * @param T $value
     */
    public function __construct(
        private readonly mixed $value,
    ) {
    }

    /**
     * @return self<T&string>
     *
     * @throws InvalidConfigurationException when the default currency is not a string
     */
    public function isStringDefaultCurrency(): self
    {
        $currency = $this->value;
        if (! is_string($currency)) {
            throw InvalidConfigurationException::becauseDefaultCurrencyIsNotString();
        }
        return new self($currency);
    }

    /**
     * The precision is an integer, i.e. not e.g. null for a value that cannot be converted to an integer.
     *
     * @return self<T&int<0, max>>
     *
     * @throws InvalidConfigurationException when the precision of the currency is not an integer or is negative
     */
    public function isNonNegativePrecisionOf(string $currency): self
    {
        $precision = $this->value;
        if (! is_int($precision)) {
            throw InvalidConfigurationException::becausePrecisionIsNotInteger($currency);
        }
        if ($precision < 0) {
            throw InvalidConfigurationException::becausePrecisionIsNegative($currency);
        }
        return new self($precision);
    }

    /**
     * The precision is an integer, i.e. not e.g. null for a value that cannot be converted to an integer.
     *
     * @return self<T&int<0, max>>
     *
     * @throws InvalidConfigurationException when the default precision is not an integer or is negative
     */
    public function isNonNegativeDefaultPrecision(): self
    {
        $precision = $this->value;
        if (! is_int($precision)) {
            throw InvalidConfigurationException::becauseDefaultPrecisionIsNotInteger();
        }
        if ($precision < 0) {
            throw InvalidConfigurationException::becauseDefaultPrecisionIsNegative();
        }
        return new self($precision);
    }

    /**
     * @return T
     */
    public function value(): mixed
    {
        return $this->value;
    }
}
