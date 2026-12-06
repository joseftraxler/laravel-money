<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when the money configuration is invalid, i.e. the default currency is not a string or is missing
 * for a validation rule or a request without a currency, or the default precision or the precision of a currency
 * is not a non-negative integer.
 */
final class InvalidConfigurationException extends \UnexpectedValueException implements MoneyException
{
    /** @internal */
    public static function becauseDefaultCurrencyIsNotString(): self
    {
        return new self('Invalid default currency, value must be a string.');
    }

    /** @internal */
    public static function becauseDefaultCurrencyIsMissing(): self
    {
        return new self('Currency must be given, because there is no default currency in the configuration (money.default_currency).');
    }

    /** @internal */
    public static function becausePrecisionIsNotInteger(string $currency): self
    {
        return new self(sprintf('Invalid precision for currency %s, value must be an integer.', $currency));
    }

    /** @internal */
    public static function becausePrecisionIsNegative(string $currency): self
    {
        return new self(sprintf('Invalid precision for currency %s, value must be greater than or equal to 0.', $currency));
    }

    /** @internal */
    public static function becauseDefaultPrecisionIsNotInteger(): self
    {
        return new self('Invalid default precision, value must be an integer.');
    }

    /** @internal */
    public static function becauseDefaultPrecisionIsNegative(): self
    {
        return new self('Invalid default precision, value must be greater than or equal to 0.');
    }
}
