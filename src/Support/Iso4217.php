<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support;

/**
 * The notation of an ISO 4217 currency code shared by the checks of a code and by the string notations of a money
 * cast and of the rule "money", which read such an argument as a currency code and another one as a column or a field.
 *
 * @internal
 */
final class Iso4217
{
    /**
     * Whether the string is a three-letter uppercase code, i.e. not e.g. "EURO", "eur" or "EUR\n".
     *
     * @phpstan-assert-if-true =non-empty-string $code
     */
    public static function isCode(string $code): bool
    {
        return preg_match('/^[A-Z]{3}\z/', $code) === 1;
    }
}
