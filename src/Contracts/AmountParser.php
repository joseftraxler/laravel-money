<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Contracts;

use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;

/**
 * Parses a localized amount for Money::fromHumanReadable(). The returned decimal is checked by the currency precision
 * as in Money::fromDecimal(), so a parser cannot create money with digits beyond it.
 */
interface AmountParser
{
    /**
     * @return numeric-string the amount in decimal notation, e.g. "-1234.56"
     *
     * @throws InvalidNumberException when the amount cannot be parsed
     */
    public function parse(string $amount, Currency $currency, string $locale): string;
}
