<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when an amount, a multiplier, a divisor or a ratio is a string that is not a number in decimal notation
 * (e.g. "1e2" or " 2"), when a value assigned to a money cast is neither money nor a number,
 * when a localized amount cannot be parsed, an amount has non-zero digits beyond the currency precision
 * or cents have a non-zero fractional part.
 */
final class InvalidNumberException extends \InvalidArgumentException implements MoneyException
{
    public static function multiplier(string $multiplier): self
    {
        return new self(self::message('Multiplier', $multiplier));
    }

    public static function divisor(string $divisor): self
    {
        return new self(self::message('Divisor', $divisor));
    }

    public static function ratio(string $ratio): self
    {
        return new self(self::message('Ratio', $ratio));
    }

    public static function notation(string $amount): self
    {
        return new self(self::message('Amount', $amount));
    }

    public static function castValue(mixed $value): self
    {
        return new self(sprintf(
            'Value must be a Money instance or a number, %s given.',
            is_string($value) ? '"' . $value . '"' : get_debug_type($value),
        ));
    }

    public static function amount(string $amount, string $locale): self
    {
        return new self(sprintf('Amount must be a number in the format of the locale "%s", "%s" given.', $locale, $amount));
    }

    public static function decimalPlaces(string $amount, int $precision): self
    {
        return new self(sprintf('Amount must not have non-zero digits beyond the currency precision of %d decimal places, "%s" given.', $precision, $amount));
    }

    public static function cents(string $cents): self
    {
        return new self(sprintf('Cents must not have a non-zero fractional part, "%s" given.', $cents));
    }

    private static function message(string $name, string $number): string
    {
        return sprintf('%s must be an integer or a number in decimal notation, "%s" given.', $name, $number);
    }
}
