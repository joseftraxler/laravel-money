<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

interface MoneyFactory
{
    /**
     * Creates money from an amount in major units. Zeros beyond the currency precision in a string amount
     * (e.g. "0.9900" from a DECIMAL(10,4) column) are accepted, non-zero digits throw instead of being truncated.
     * Floats are used with 15 significant digits and rounded half up to the currency precision (1.005 as 1.01).
     *
     * @param int|float|numeric-string $decimal
     * @param non-empty-string|Currencyable $currency
     *
     * @throws InvalidNumberException when the amount is not a number in decimal notation, a float amount is NAN or INF
     *                                or a string amount has non-zero digits beyond the currency precision
     * @throws InvalidCurrencyException when the currency code is not a three-letter code
     */
    public static function fromDecimal(int|float|string $decimal, string|Currencyable $currency): static;

    /**
     * Creates money from an amount in minor units. A fractional part of zeros (e.g. "150.00" from a DECIMAL column)
     * is accepted, a non-zero fractional part throws instead of being truncated.
     *
     * @param int|numeric-string $cents
     * @param non-empty-string|Currencyable $currency
     *
     * @throws InvalidNumberException when the cents are not a number in decimal notation or have a non-zero fractional part
     * @throws InvalidCurrencyException when the currency code is not a three-letter code
     */
    public static function fromCents(int|string $cents, string|Currencyable $currency): static;

    /**
     * Creates money from a localized amount, e.g. "1 234,56" or "1 234,56 Kč" in cs_CZ, exactly without converting
     * it through a float. It is the counterpart of toHumanReadable() and toHumanReadableAmount(). The amount is parsed
     * by the bound AmountParser, the decimal it returns is checked as in fromDecimal().
     *
     * @param non-empty-string|Currencyable $currency
     * @param string|null $locale the application locale by default
     *
     * @throws InvalidNumberException when the amount is not in the format of the locale
     *                                or has non-zero digits beyond the currency precision
     * @throws InvalidCurrencyException when the currency code is not a three-letter code
     */
    public static function fromHumanReadable(string $amount, string|Currencyable $currency, ?string $locale = null): static;

    /**
     * @param non-empty-string|Currencyable $currency
     *
     * @throws InvalidCurrencyException when the currency code is not a three-letter code
     */
    public static function zero(string|Currencyable $currency): static;
}
