<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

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
     * @param non-empty-string|Currencyable $currency
     */
    public static function zero(string|Currencyable $currency): static;
}
