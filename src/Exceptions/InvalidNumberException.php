<?php

declare(strict_types=1);

namespace JosefTraxler\LaravelMoney\Exceptions;

/**
 * Thrown when a multiplier or a divisor is a string that is not a number in decimal notation (e.g. "1e2" or " 2").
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

    private static function message(string $name, string $number): string
    {
        return sprintf('%s must be an integer or a number in decimal notation, "%s" given.', $name, $number);
    }
}
