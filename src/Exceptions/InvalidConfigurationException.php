<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when the money configuration is invalid, i.e. the default currency is not a string
 * or the default precision or the precision of a currency is not a non-negative integer.
 */
final class InvalidConfigurationException extends \UnexpectedValueException implements MoneyException
{
    public static function defaultCurrency(): self
    {
        return new self('Invalid default currency, value must be a string.');
    }

    public static function precision(string $currency): self
    {
        return new self(sprintf('Invalid precision for currency %s, value must be an integer.', $currency));
    }

    public static function negativePrecision(string $currency): self
    {
        return new self(sprintf('Invalid precision for currency %s, value must be greater than or equal to 0.', $currency));
    }

    public static function defaultPrecision(): self
    {
        return new self('Invalid default precision, value must be an integer.');
    }

    public static function negativeDefaultPrecision(): self
    {
        return new self('Invalid default precision, value must be greater than or equal to 0.');
    }
}
