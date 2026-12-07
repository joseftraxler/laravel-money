<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Rules;

use JosefTraxler\LaravelMoney\Contracts;
use JosefTraxler\LaravelMoney\Exceptions\InvalidNumberException;
use JosefTraxler\LaravelMoney\Facades\AmountParser;
use JosefTraxler\LaravelMoney\Support\Calculator;
use JosefTraxler\LaravelMoney\Support\CurrencyWithPrecision;
use JosefTraxler\LaravelMoney\Support\FloatConverter;

/**
 * Reads the validated input of the rule MoneyAmount the same way for the amount, its currency and the bounds
 * of its comparisons: an amount as a decimal number or in the format of a locale and the name of another field
 * relative to the validated one.
 *
 * @internal
 */
final class ValidatedInput
{
    /**
     * An amount as a decimal number, a float with 15 significant digits as by Money::fromDecimal(), null when
     * it is not an integer, a finite float or a string in decimal notation.
     *
     * @return numeric-string|null
     */
    public static function amountOf(mixed $value): ?string
    {
        return match (true) {
            is_int($value) => (string) $value,
            is_float($value) && is_finite($value) => FloatConverter::toDecimal($value),
            is_string($value) && Calculator::isAmountNotation($value) => $value,
            default => null,
        };
    }

    /**
     * An amount in the format of the locale read by the bound AmountParser as Money::fromHumanReadable() reads it
     * (and as MoneyInput reads its input), null when it is not an amount. Unlike Money::fromHumanReadable(),
     * an amount with non-zero digits beyond the precision of the currency gives its decimal, so that the rule
     * reports the decimal places. The decimal of a custom parser is checked as by amountOf().
     *
     * @return numeric-string|null
     */
    public static function humanReadableAmountOf(string $value, Contracts\Currency $currency, string $locale): ?string
    {
        try {
            return self::amountOf(AmountParser::parse($value, $currency, $locale));
        } catch (InvalidNumberException) {
            // the parser rejects non-zero digits beyond the precision, the amount is read again with a precision above
            // its length, whose decimal places the parser accepts (and does not read the decimal separator
            // as an ambiguous grouping one by them)
            try {
                $amount = self::amountOf(AmountParser::parse($value, new CurrencyWithPrecision($currency, strlen($value)), $locale));
            } catch (InvalidNumberException) {
                return null;
            }
        }

        return $amount !== null && Calculator::hasDigitsBeyond($amount, $currency->getPrecision()) ? $amount : null;
    }

    /**
     * The field with its asterisks replaced by the keys at the same positions in the validated attribute,
     * e.g. "items.2.currency" for "items.*.currency" and "items.2.price".
     */
    public static function fieldWithKeysOf(string $field, string $attribute): string
    {
        $keys = explode('.', $attribute);
        $segments = explode('.', $field);
        foreach ($segments as $position => $segment) {
            if ($segment === '*' && isset($keys[$position])) {
                $segments[$position] = $keys[$position];
            }
        }
        return implode('.', $segments);
    }
}
