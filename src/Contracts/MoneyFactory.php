<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

interface MoneyFactory
{
    /**
     * @param int|float|numeric-string $decimal
     * @param non-empty-string|Currencyable $currency
     */
    public static function fromDecimal(int|float|string $decimal, string|Currencyable $currency): static;

    /**
     * @param int|numeric-string $cents
     * @param non-empty-string|Currencyable $currency
     */
    public static function fromCents(int|string $cents, string|Currencyable $currency): static;

    /**
     * Creates money from a localized amount, e.g. "1 234,56" or "1 234,56 Kč" in cs_CZ, exactly without converting
     * it through a float. It is the counterpart of toHumanReadable() and toHumanReadableAmount().
     *
     * @param non-empty-string|Currencyable $currency
     * @param string|null $locale the application locale by default
     *
     * @throws InvalidNumberException when the amount is not in the format of the locale
     *                                or has non-zero digits beyond the currency precision
     */
    public static function fromHumanReadable(string $amount, string|Currencyable $currency, ?string $locale = null): static;

    /**
     * @param non-empty-string|Currencyable $currency
     */
    public static function zero(string|Currencyable $currency): static;
}
