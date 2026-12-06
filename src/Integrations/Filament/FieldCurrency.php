<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Filament;

use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;

/**
 * The currency of MoneyInput read from the value that gives it: a currency code, a Currencyable or a case of a backed
 * enum, which may also be the state of another field of the form.
 *
 * @internal used by MoneyInput
 */
final class FieldCurrency
{
    /**
     * The currency, null when the value is missing or not a currency code (e.g. no currency selected yet). A case
     * of a backed enum without Currencyable (e.g. the state of a select with the options of an enum) is read
     * by its value.
     */
    public static function of(mixed $currency): ?Contracts\Currency
    {
        // e.g. the case of an enum of the options of a select, which Filament casts the state to
        if ($currency instanceof \BackedEnum && ! $currency instanceof Contracts\Currencyable) {
            $currency = $currency->value;
        }

        if ((! is_string($currency) || $currency === '') && ! $currency instanceof Contracts\Currencyable) {
            return null;
        }
        try {
            return Currency::of($currency);
        } catch (InvalidCurrencyException) {
            return null;
        }
    }
}
