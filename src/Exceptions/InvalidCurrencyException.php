<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when a currency code is not a three-letter ISO 4217-style code (e.g. "EURO" or "EUR\n")
 * or when a currency column of a money cast contains neither a currency code nor a Currencyable instance.
 */
final class InvalidCurrencyException extends \InvalidArgumentException implements MoneyException
{
    /** @internal */
    public static function becauseCodeIsNotIso4217(string $code): self
    {
        return new self(sprintf('Currency code must be a valid ISO 4217 code, "%s" given.', $code));
    }

    /** @internal */
    public static function becauseCurrencyIsNeitherCodeNorCurrencyable(mixed $currency): self
    {
        return new self(sprintf('Currency must be a currency code or an instance of Currencyable, %s given.', get_debug_type($currency)));
    }
}
