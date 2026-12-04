<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Support\Rules;

use JosefTraxler\LaravelMoney\Support\Calculator;
use JosefTraxler\LaravelMoney\Support\FloatConverter;

/**
 * Reads the validated input of the rule MoneyAmount the same way for the amount, its currency and the bounds
 * of its comparisons: an amount as a decimal number and the name of another field relative to the validated one.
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
