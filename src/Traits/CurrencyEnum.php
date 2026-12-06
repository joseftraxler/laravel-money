<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Traits;

use Illuminate\Support\Facades\App;
use JosefTraxler\LaravelMoney\Currency;
use JosefTraxler\LaravelMoney\Exceptions\InvalidCurrencyException;
use JosefTraxler\LaravelMoney\Facades\MoneyFormatter;
use JosefTraxler\LaravelMoney\Support\Assert;
use JosefTraxler\LaravelMoney\Support\CurrencyNames;

/**
 * Implements Currencyable for a string-backed enum of currencies whose cases are ISO 4217 codes, e.g. `case EUR = 'EUR'`,
 * with the symbol, the name and the precision of the currency.
 *
 * @phpstan-require-implements \JosefTraxler\LaravelMoney\Contracts\Currencyable
 * @phpstan-require-implements \BackedEnum
 */
trait CurrencyEnum
{
    /**
     * @throws InvalidCurrencyException when the value of the case is not an ISO 4217 code (e.g. "EURO" or "eur")
     */
    public function getCode(): string
    {
        return Assert::thatCurrencyCode((string) $this->value)->isIso4217()->value();
    }

    /**
     * The symbol of the currency for the locale (of the application by default), e.g. "€" for EUR in en.
     */
    public function getSymbol(?string $locale = null): string
    {
        return MoneyFormatter::humanReadableCurrency($this, $locale);
    }

    /**
     * The name of the currency for the locale (of the application by default), e.g. "česká koruna" for CZK in cs,
     * or its code when ext-intl has no name for it.
     *
     * @return non-empty-string
     */
    public function getName(?string $locale = null): string
    {
        return CurrencyNames::of($this->getCode(), $locale ?? App::getLocale());
    }

    /**
     * The precision of the currency from the configuration, as Currency::of() reads it.
     *
     * @return non-negative-int
     */
    public function getPrecision(): int
    {
        return Currency::of($this)->getPrecision();
    }
}
