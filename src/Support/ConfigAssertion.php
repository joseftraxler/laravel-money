<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

use JosefTraxler\LaravelMoney\Exceptions\InvalidConfigurationException;

/**
 * Assertions on a value of the money configuration, created by Assert::config(). Methods as… check the value
 * and return it with the narrowed type.
 *
 * @internal
 */
final class ConfigAssertion
{
    public function __construct(
        private readonly mixed $value,
    ) {
    }

    /**
     * @throws InvalidConfigurationException when the default currency is not a string
     */
    public function asDefaultCurrencyCode(): string
    {
        $code = $this->value;
        if (! is_string($code)) {
            throw InvalidConfigurationException::becauseDefaultCurrencyIsNotString();
        }
        return $code;
    }

    /**
     * An integer or a string of an integer (e.g. from an environment variable) that is not negative.
     *
     * @return non-negative-int
     *
     * @throws InvalidConfigurationException when the precision of the currency is not an integer or is negative
     */
    public function asNonNegativePrecisionOf(string $currency): int
    {
        $precision = filter_var($this->value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE)
            ?? throw InvalidConfigurationException::becausePrecisionIsNotInteger($currency);
        if ($precision < 0) {
            throw InvalidConfigurationException::becausePrecisionIsNegative($currency);
        }
        return $precision;
    }

    /**
     * An integer or a string of an integer (e.g. from an environment variable) that is not negative.
     *
     * @return non-negative-int
     *
     * @throws InvalidConfigurationException when the default precision is not an integer or is negative
     */
    public function asNonNegativeDefaultPrecision(): int
    {
        $precision = filter_var($this->value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE)
            ?? throw InvalidConfigurationException::becauseDefaultPrecisionIsNotInteger();
        if ($precision < 0) {
            throw InvalidConfigurationException::becauseDefaultPrecisionIsNegative();
        }
        return $precision;
    }
}
