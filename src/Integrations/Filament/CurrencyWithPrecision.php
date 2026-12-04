<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Integrations\Filament;

use JosefTraxler\LaravelMoney\Contracts;

/**
 * A currency with another precision than in the configuration, so that the parser reads an amount with more
 * decimal places than the currency without throwing, only to report them in the validation of MoneyInput.
 *
 * @internal created by LocalizedMoneyAmount
 */
final readonly class CurrencyWithPrecision implements Contracts\Currency
{
    /**
     * @param non-negative-int $precision
     */
    public function __construct(
        private Contracts\Currency $currency,
        private int $precision,
    ) {
    }

    public function getCode(): string
    {
        return $this->currency->getCode();
    }

    public function equals(Contracts\Currencyable|string $currency): bool
    {
        return $this->currency->equals($currency);
    }

    public function getPrecision(): int
    {
        return $this->precision;
    }

    public function __toString(): string
    {
        return (string) $this->currency;
    }
}
